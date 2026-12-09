-- The paphoto publish service for Lightroom Classic.
--
--  * Each published collection is linked to one gallery of the website.
--  * Publishing uploads new photos, and re-uploads photos that were edited in
--    Lightroom (develop changes, or a changed title or caption).
--  * Removing a photo from a published collection deletes it from the website.
--  * Library > Plug-in Extras > "Pull changes from paphoto" brings edits made on
--    the website back into Lightroom.

local LrDialogs = import 'LrDialogs'
local LrErrors = import 'LrErrors'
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

-- The camera shown beside the service name under "Publish Services".
provider.small_icon = 'small_icon.png'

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

-- The value of the gallery menu that stands for "create a new gallery".
local NEW_GALLERY = 'new'

-- The galleries to offer. They are loaded from the website when the window opens (so a
-- gallery made a moment ago is there), and fall back to the list saved by "Connect".
local function currentGalleries(publishSettings)
	if LrTasks.canYield() and (publishSettings.siteUrl or '') ~= '' and (publishSettings.token or '') ~= '' then
		local response = API.galleries(publishSettings)

		if response.ok and response.data and type(response.data.data) == 'table' then
			return response.data.data
		end
	end

	return galleriesOf(publishSettings)
end

-- The settings of a published collection: the gallery it is published to, and for that
-- gallery an optional password. The password fields are only used while the window is
-- closed and are emptied straight away, so the password is never kept.
function provider.viewForCollectionSettings(f, publishSettings, info)
	local collectionSettings = assert(info.collectionSettings)
	local galleries = currentGalleries(publishSettings)
	local items = { { title = 'Choose a gallery…', value = '' } }
	local protectedById = {}
	local known = {}

	for _, gallery in ipairs(galleries) do
		local id = tostring(gallery.id)

		known[id] = true
		protectedById[id] = gallery.protected == true
		items[#items + 1] = {
			title = gallery.name .. (gallery.protected and '  (password)' or ''),
			value = id,
		}

		-- A collection named like a gallery is linked to it by default.
		if (collectionSettings.galleryId == nil or collectionSettings.galleryId == '')
			and info.name and gallery.name:lower() == info.name:lower() then
			collectionSettings.galleryId = id
		end
	end

	-- A gallery chosen earlier that is missing from the list (the website could not be reached).
	local chosen = collectionSettings.galleryId

	if chosen and chosen ~= '' and chosen ~= NEW_GALLERY and not known[tostring(chosen)] then
		items[#items + 1] = { title = 'Gallery ' .. tostring(chosen), value = tostring(chosen) }
	end

	items[#items + 1] = { title = '＋ Create a new gallery…', value = NEW_GALLERY }

	if collectionSettings.galleryId == nil then
		collectionSettings.galleryId = ''
	end

	if collectionSettings.newGalleryName == nil or collectionSettings.newGalleryName == '' then
		collectionSettings.newGalleryName = info.name or ''
	end

	collectionSettings.newGalleryCode = collectionSettings.newGalleryCode or ''
	collectionSettings.galleryPassword = ''
	collectionSettings.removePassword = false

	local function isNew(value)
		return value == NEW_GALLERY
	end

	local function isExisting(value)
		return value ~= nil and value ~= '' and value ~= NEW_GALLERY
	end

	local function canRemovePassword(value)
		return isExisting(value) and protectedById[tostring(value)] ~= false
	end

	local function chosenGallery(value)
		return value ~= nil and value ~= ''
	end

	local function galleryBinding(transform)
		return bind { key = 'galleryId', object = collectionSettings, transform = transform }
	end

	return f:column {
		spacing = f:control_spacing(),

		f:row {
			f:static_text { title = 'Gallery', alignment = 'right', width = 90 },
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

		-- Only shown when "Create a new gallery…" is chosen.
		f:column {
			visible = galleryBinding(isNew),
			spacing = f:control_spacing(),

			f:row {
				f:static_text { title = 'Name', alignment = 'right', width = 90 },
				f:edit_field { value = bind { key = 'newGalleryName', object = collectionSettings }, width_in_chars = 30 },
			},
			f:row {
				f:static_text { title = 'Code', alignment = 'right', width = 90 },
				f:edit_field {
					value = bind { key = 'newGalleryCode', object = collectionSettings },
					width_in_chars = 8,
					tooltip = 'Two to six capital letters or digits, for example PEO. It starts every image SKU and cannot be changed later.',
				},
				f:static_text { title = 'For example PEO (cannot be changed later)', width_in_chars = 30 },
			},
		},

		-- Shown for a new gallery and for an existing one.
		f:column {
			visible = galleryBinding(chosenGallery),
			spacing = f:control_spacing(),

			f:row {
				f:static_text { title = 'Password', alignment = 'right', width = 90 },
				f:password_field { value = bind { key = 'galleryPassword', object = collectionSettings }, width_in_chars = 30 },
			},
			f:row {
				f:static_text { title = '', width = 90 },
				f:static_text {
					title = 'Optional. A gallery with a password is a hidden client gallery. Leave empty to keep a public gallery public, or to keep the current password. At least 6 characters.',
					width_in_chars = 40,
					height_in_lines = 3,
				},
			},
		},

		-- Only shown for an existing gallery that has a password.
		f:row {
			visible = galleryBinding(canRemovePassword),
			f:static_text { title = '', width = 90 },
			f:checkbox {
				title = 'Remove the password and make this gallery public',
				value = bind { key = 'removePassword', object = collectionSettings },
			},
		},
	}
end

-- Applies the gallery part of the window when it is saved: creates the new gallery, or
-- sets or removes the password of the chosen one. Returns the gallery to publish to.
local function applyGallerySettings(publishSettings, collectionSettings)
	local galleryId = collectionSettings.galleryId or ''
	local password = collectionSettings.galleryPassword or ''
	local removePassword = collectionSettings.removePassword == true

	-- The password is never kept in the collection's settings.
	collectionSettings.galleryPassword = ''
	collectionSettings.removePassword = false

	-- A password is only sent over an encrypted connection.
	if password ~= '' and galleryId ~= '' and not API.isSecure(publishSettings) then
		report('paphoto', 'The password was not sent, because the site address does not start with https://. Use the https address in the settings of the paphoto service.', 'warning')

		return galleryId == NEW_GALLERY and '' or galleryId
	end

	if galleryId == NEW_GALLERY then
		local fields = {
			name = collectionSettings.newGalleryName or '',
			code = collectionSettings.newGalleryCode or '',
		}

		if password ~= '' then
			fields.password = password
		end

		local created = API.createGallery(publishSettings, fields)

		if created.ok and created.data and created.data.data then
			local gallery = created.data.data

			collectionSettings.galleryId = tostring(gallery.id)
			collectionSettings.newGalleryName = ''
			collectionSettings.newGalleryCode = ''

			report(
				'paphoto',
				string.format(
					'Created the %s gallery "%s".',
					gallery.protected and 'password protected' or 'public',
					tostring(gallery.name)
				),
				'info'
			)

			return tostring(gallery.id)
		end

		-- Keep what was typed so that the window can be opened again to fix it.
		report('paphoto', 'The gallery was not created: ' .. tostring(created.message), 'critical')

		return ''
	end

	if galleryId ~= '' and (password ~= '' or removePassword) then
		local fields = removePassword and { remove_password = true } or { password = password }
		local updated = API.updateGallery(publishSettings, galleryId, fields)

		if updated.ok then
			report(
				'paphoto',
				removePassword and 'The password was removed. The gallery is now public.' or 'The password was changed.',
				'info'
			)
		else
			report('paphoto', 'The password was not changed: ' .. tostring(updated.message), 'critical')
		end
	end

	return galleryId
end

-- Creates a gallery or changes its password if asked to, then moves the photos already
-- published from this collection when its gallery is changed.
function provider.updateCollectionSettings(publishSettings, info)
	local collection = info.publishedCollection
	local collectionSettings = info.collectionSettings

	if not collectionSettings then
		return
	end

	local move = function()
		local galleryId = applyGallerySettings(publishSettings, collectionSettings)

		if not collection or galleryId == '' or galleryId == NEW_GALLERY then
			return
		end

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

-- The gallery to publish to: the one chosen in the settings of the collection. When none was
-- saved (a collection made before it was chosen, or settings that were not stored), a gallery
-- with the same name as the collection is used.
local function galleryForCollection(settings, info)
	local galleryId = info.collectionSettings and info.collectionSettings.galleryId or ''

	if galleryId ~= '' and galleryId ~= NEW_GALLERY then
		return tostring(galleryId)
	end

	local name = (info.name or ''):lower()

	if name ~= '' then
		for _, gallery in ipairs(currentGalleries(settings)) do
			if tostring(gallery.name):lower() == name then
				return tostring(gallery.id)
			end
		end
	end

	return ''
end

function provider.processRenderedPhotos(functionContext, exportContext)
	local exportSession = exportContext.exportSession
	local settings = exportContext.propertyTable
	local info = exportContext.publishedCollectionInfo
	local galleryId = galleryForCollection(settings, info)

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
			rendition:uploadFailed(string.format(
				'No gallery is set for the collection "%s". Right-click the collection, choose Edit Collection, pick a gallery (or create one) and click Save, then publish again.',
				tostring(info.name or '')
			))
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
	local changes = {}
	local failures = {}
	local known = {}

	-- LrTasks.pcall, not pcall: plain pcall cannot be yielded across, and LrHttp yields,
	-- which fails with "Yielding is not allowed within a C or metamethod call".
	local loaded, loadedKnown = LrTasks.pcall(Sync.load)

	if loaded and type(loadedKnown) == 'table' then
		known = loadedKnown
	end

	for _, photoId in ipairs(arrayOfPhotoIds or {}) do
		-- Any error (an unreadable answer, a dropped connection) must not stop the other photos.
		local called, response = LrTasks.pcall(API.deletePhoto, publishSettings, photoId)

		if not called then
			failures[#failures + 1] = tostring(response)
		-- A photo that is already gone from the website counts as deleted.
		elseif response.ok or response.status == 404 then
			changes[Sync.key(publishSettings.siteUrl, photoId)] = false
			deletedCallback(photoId)
		else
			failures[#failures + 1] = response.message or 'Unknown error.'
		end
	end

	LrTasks.pcall(Sync.save, known, changes)

	if #failures > 0 then
		-- Photos that were not confirmed stay in the collection. Throwing shows this readable
		-- message instead of Lightroom's "did not call deletedCallback" internal error.
		LrErrors.throwUserError(string.format(
			'%d of %d photos could not be deleted from the paphoto website, so they were kept in the collection: %s',
			#failures,
			#arrayOfPhotoIds,
			failures[1]
		))
	end
end

return provider
