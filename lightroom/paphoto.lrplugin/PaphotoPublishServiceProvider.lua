-- The paphoto publish service for Lightroom Classic.
--
--  * Each published collection is linked to one gallery of the website.
--  * Publishing uploads new photos, and re-uploads photos that were edited in
--    Lightroom (develop changes, or a changed title or caption).
--  * Removing a photo from a published collection deletes it from the website.
--  * Library > Plug-in Extras > "Pull changes from paphoto" brings edits made on
--    the website back into Lightroom.

local LrDialogs = import 'LrDialogs'
local LrFileUtils = import 'LrFileUtils'
local LrHttp = import 'LrHttp'
local LrPathUtils = import 'LrPathUtils'
local LrTasks = import 'LrTasks'
local LrView = import 'LrView'

local API = require 'PaphotoAPI'
local JSON = require 'JSON'
local Sync = require 'PaphotoSync'

local bind = LrView.bind
local share = LrView.share

local provider = {}

-- Makes this a publish service: photos are published, not exported once.
provider.supportsIncrementalPublish = 'only'

provider.canExportVideo = false
provider.allowFileFormats = { 'JPEG' }
provider.allowColorSpaces = { 'sRGB' }
provider.hidePrintResolution = true
provider.hideSections = { 'exportLocation', 'fileNaming' }

provider.exportPresetFields = {
	{ key = 'siteUrl', default = '' },
	{ key = 'token', default = '' },
	-- The galleries of the website, saved by the "Connect" button as JSON text.
	{ key = 'galleriesJson', default = '' },
}

-- A change of the title or caption sends the photo to "Modified Photos to Re-Publish".
function provider.metadataThatTriggersRepublish(publishSettings)
	return {
		default = false,
		title = true,
		caption = true,
		dateCreated = true,
	}
end

function provider.getCollectionBehaviorInfo(publishSettings)
	return {
		defaultCollectionName = 'Unsorted',
		defaultCollectionCanBeDeleted = true,
		canAddCollection = true,
		maxCollectionSetDepth = 0,
	}
end

provider.titleForPublishedCollection = 'Gallery'
provider.titleForPublishedCollection_standalone = 'Gallery'
provider.titleForPublishedCollectionSet = 'Set'
provider.titleForPublishedSmartCollection = 'Smart gallery'
provider.titleForGoToPublishedPhoto = 'Show on the website'

function provider.goToPublishedPhoto(publishSettings, info)
	if info.publishedUrl and info.publishedUrl ~= '' then
		LrHttp.openUrlInBrowser(info.publishedUrl)
	end
end

local function galleriesOf(propertyTable)
	local data = JSON.decode(propertyTable.galleriesJson or '')

	return (type(data) == 'table' and data) or {}
end

local function report(title, message, kind)
	LrDialogs.message(title, message, kind or 'info')
end

-- The settings of the service: the website and the token that may use it.
function provider.startDialog(propertyTable)
	propertyTable.connectionStatus = ''
end

function provider.sectionsForTopOfDialog(f, propertyTable)
	return {
		{
			title = 'paphoto website',
			synopsis = bind 'siteUrl',

			f:row {
				f:static_text { title = 'Site address', alignment = 'right', width = share 'label' },
				f:edit_field {
					value = bind 'siteUrl',
					width_in_chars = 40,
					immediate = true,
					tooltip = 'For example https://paularmstrong.photography',
				},
			},

			f:row {
				f:static_text { title = 'API token', alignment = 'right', width = share 'label' },
				f:edit_field {
					value = bind 'token',
					width_in_chars = 40,
					immediate = true,
					tooltip = 'Create one on the website under Settings > API tokens.',
				},
			},

			f:row {
				f:static_text { title = '', width = share 'label' },
				f:push_button {
					title = 'Connect and load galleries',
					action = function(button)
						button.enabled = false
						propertyTable.connectionStatus = 'Connecting…'

						LrTasks.startAsyncTask(function()
							local ping = API.ping(propertyTable)

							if not ping.ok then
								propertyTable.connectionStatus = ping.message
							else
								local galleries = API.galleries(propertyTable)

								if galleries.ok then
									local list = (galleries.data and galleries.data.data) or {}

									propertyTable.galleriesJson = JSON.encode(list)
									propertyTable.connectionStatus = string.format(
										'Connected as %s. %d galleries found.',
										tostring(ping.data and ping.data.user or '?'),
										#list
									)
								else
									propertyTable.connectionStatus = galleries.message
								end
							end

							button.enabled = true
						end)
					end,
				},
				f:static_text { title = bind 'connectionStatus', fill_horizontal = 1, width_in_chars = 40 },
			},
		},
	}
end

-- The settings of a published collection: the gallery it is published to.
function provider.viewForCollectionSettings(f, publishSettings, info)
	local collectionSettings = assert(info.collectionSettings)
	local galleries = galleriesOf(publishSettings)
	local items = { { title = 'Choose a gallery…', value = '' } }

	for _, gallery in ipairs(galleries) do
		items[#items + 1] = { title = gallery.name, value = tostring(gallery.id) }

		-- A collection named like a gallery is linked to it by default.
		if (collectionSettings.galleryId == nil or collectionSettings.galleryId == '')
			and info.name and gallery.name:lower() == info.name:lower() then
			collectionSettings.galleryId = tostring(gallery.id)
		end
	end

	if collectionSettings.galleryId == nil then
		collectionSettings.galleryId = ''
	end

	if #galleries == 0 then
		return f:column {
			spacing = f:control_spacing(),
			f:static_text {
				title = 'No galleries are known yet. Close this window, open the settings of the paphoto service and press "Connect and load galleries".',
				width_in_chars = 50,
				height_in_lines = 3,
			},
		}
	end

	return f:column {
		spacing = f:control_spacing(),
		f:row {
			f:static_text { title = 'Gallery', alignment = 'right', width = 60 },
			f:popup_menu {
				value = bind { key = 'galleryId', object = collectionSettings },
				items = items,
				width_in_chars = 30,
			},
		},
		f:static_text {
			title = 'Photos in this collection are published to this gallery on the website.',
			width_in_chars = 50,
			height_in_lines = 2,
		},
	}
end

-- Moves the photos already published from this collection when its gallery is changed.
function provider.updateCollectionSettings(publishSettings, info)
	local collection = info.publishedCollection
	local galleryId = info.collectionSettings and info.collectionSettings.galleryId

	if not collection or not galleryId or galleryId == '' then
		return
	end

	local move = function()
		local failed = 0

		for _, published in ipairs(collection:getPublishedPhotos()) do
			local remoteId = published:getRemoteId()

			if remoteId then
				local response = API.updatePhoto(publishSettings, remoteId, { gallery_id = tonumber(galleryId) })

				if not response.ok and response.status ~= 404 then
					failed = failed + 1
				end
			end
		end

		if failed > 0 then
			report('paphoto', string.format('%d photos could not be moved to the new gallery. Publish the collection again to retry.', failed), 'warning')
		end
	end

	-- Publishing always sends the gallery too, so only photos that are already
	-- published need moving now.
	if LrTasks.canYield() then
		move()
	else
		LrTasks.startAsyncTask(move)
	end
end

local function renderedFileName(path)
	return LrPathUtils.leafName(path)
end

-- Adds or updates one photo on the website. Returns the photo of the website, or nil and a message.
local function publishPhoto(settings, rendition, path, galleryId)
	local photo = rendition.photo
	local title = Sync.titleFor(photo)
	local description = Sync.descriptionFor(photo)
	local fileName = renderedFileName(path)
	local remoteId = rendition.publishedPhotoId

	if remoteId then
		local replaced = API.replaceFile(settings, remoteId, path, fileName)

		if replaced.ok then
			local updated = API.updatePhoto(settings, remoteId, {
				title = title,
				description = description,
				gallery_id = tonumber(galleryId),
			})

			if updated.ok then
				return updated.data.data
			end

			return nil, updated.message
		end

		-- The photo was deleted on the website: publish it again as a new one.
		if replaced.status ~= 404 then
			return nil, replaced.message
		end
	end

	local created = API.uploadPhoto(settings, galleryId, path, fileName, title, description)

	if created.ok and created.data and created.data.data then
		return created.data.data
	end

	return nil, created.message or 'The website sent an unexpected answer.'
end

function provider.processRenderedPhotos(functionContext, exportContext)
	local exportSession = exportContext.exportSession
	local settings = exportContext.propertyTable
	local info = exportContext.publishedCollectionInfo
	local galleryId = info.collectionSettings and info.collectionSettings.galleryId or ''
	local count = exportSession:countRenditions()

	local progress = exportContext:configureProgress {
		title = count > 1 and string.format('Publishing %d photos to paphoto', count) or 'Publishing one photo to paphoto',
	}

	local known = Sync.load()
	local changes = {}

	for index, rendition in exportContext:renditions { stopIfCanceled = true } do
		progress:setPortionComplete((index - 1) / count)

		local rendered, pathOrMessage = rendition:waitForRender()

		if progress:isCanceled() then
			break
		end

		if not rendered then
			rendition:uploadFailed(pathOrMessage)
		elseif galleryId == '' then
			rendition:uploadFailed('Choose a gallery in the settings of this collection first.')
			LrFileUtils.delete(pathOrMessage)
		else
			local remote, message = publishPhoto(settings, rendition, pathOrMessage, galleryId)

			if remote then
				rendition:recordPublishedPhotoId(tostring(remote.id))
				rendition:recordPublishedPhotoUrl(remote.url or '')

				changes[Sync.key(settings.siteUrl, remote.id)] = Sync.fingerprint(
					Sync.titleFor(rendition.photo),
					Sync.descriptionFor(rendition.photo)
				)
			else
				rendition:uploadFailed(message)
			end

			LrFileUtils.delete(pathOrMessage)
		end
	end

	progress:done()

	Sync.save(known, changes)
end

-- Photos that were removed from a published collection are deleted from the website.
function provider.deletePhotosFromPublishedCollection(publishSettings, arrayOfPhotoIds, deletedCallback)
	local known = Sync.load()
	local changes = {}
	local failures = {}

	for _, photoId in ipairs(arrayOfPhotoIds) do
		local response = API.deletePhoto(publishSettings, photoId)

		-- A photo that is already gone from the website counts as deleted.
		if response.ok or response.status == 404 then
			changes[Sync.key(publishSettings.siteUrl, photoId)] = false
			deletedCallback(photoId)
		else
			failures[#failures + 1] = response.message
		end
	end

	Sync.save(known, changes)

	if #failures > 0 then
		report('paphoto', string.format('%d photos could not be deleted from the website: %s', #failures, failures[1]), 'warning')
	end
end

return provider
