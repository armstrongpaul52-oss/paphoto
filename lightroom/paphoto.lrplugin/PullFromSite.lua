-- Library > Plug-in Extras > Pull changes from paphoto
--
-- Compares the title and description of every published photo with the website:
--   * changed on the website only            -> copied into Lightroom
--   * changed in Lightroom only              -> left alone (publish it to send it)
--   * changed in both places                 -> reported, nothing is overwritten
--   * deleted from the website               -> offered for removal from the collection

local LrApplication = import 'LrApplication'
local LrDialogs = import 'LrDialogs'
local LrFunctionContext = import 'LrFunctionContext'
local LrProgressScope = import 'LrProgressScope'
local LrTasks = import 'LrTasks'

local API = require 'PaphotoAPI'
local Sync = require 'PaphotoSync'

local function collectionsOf(parent, found)
	for _, collection in ipairs(parent:getChildCollections()) do
		found[#found + 1] = collection
	end

	for _, set in ipairs(parent:getChildCollectionSets()) do
		collectionsOf(set, found)
	end

	return found
end

local function shorten(text, length)
	if #text <= length then
		return text
	end

	return text:sub(1, length - 1) .. '…'
end

local function pullService(service, catalog, progress)
	local settings = service:getPublishSettings()
	local summary = { service = service:getName(), conflicts = {} }

	if not settings or (settings.siteUrl or '') == '' or (settings.token or '') == '' then
		summary.error = 'The service has no website or token yet.'

		return summary
	end

	-- Every published photo of the service, by the id it has on the website.
	local entries = {}
	local ids = {}

	for _, collection in ipairs(collectionsOf(service, {})) do
		for _, published in ipairs(collection:getPublishedPhotos()) do
			local remoteId = published:getRemoteId()

			if remoteId and not entries[remoteId] then
				entries[remoteId] = { photo = published:getPhoto(), collection = collection, published = published }
				ids[#ids + 1] = remoteId
			end
		end
	end

	if #ids == 0 then
		return summary
	end

	progress:setCaption('Asking the website about ' .. #ids .. ' photos…')

	local ok, found = API.findPhotos(settings, ids)

	if not ok then
		summary.error = found

		return summary
	end

	local known = Sync.load()
	local changes = {}
	local updates = {}
	local missing = {}

	for _, remoteId in ipairs(ids) do
		local entry = entries[remoteId]
		local site = found[remoteId]
		local key = Sync.key(settings.siteUrl, remoteId)

		if not site then
			missing[#missing + 1] = entry
		else
			local siteTitle = site.title or ''
			local siteDescription = site.description or ''
			local lightroomTitle = Sync.titleFor(entry.photo)
			local lightroomDescription = Sync.descriptionFor(entry.photo)

			local siteFingerprint = Sync.fingerprint(siteTitle, siteDescription)
			local lightroomFingerprint = Sync.fingerprint(lightroomTitle, lightroomDescription)
			local remembered = known[key]

			if siteFingerprint == lightroomFingerprint then
				changes[key] = siteFingerprint
			elseif remembered == lightroomFingerprint then
				updates[#updates + 1] = {
					key = key,
					photo = entry.photo,
					title = siteTitle,
					description = siteDescription,
					fingerprint = siteFingerprint,
					was = lightroomTitle,
				}
			elseif remembered == siteFingerprint then
				-- Only Lightroom changed: it goes to the website the next time it is published.
				changes[key] = remembered
			else
				summary.conflicts[#summary.conflicts + 1] = lightroomTitle
			end
		end
	end

	summary.missingEntries = missing
	summary.updates = updates
	summary.known = known
	summary.changes = changes

	return summary
end

local function apply(catalog, summaries)
	for _, summary in ipairs(summaries) do
		if summary.updates then
			catalog:withWriteAccessDo('Pull changes from paphoto', function()
				for _, update in ipairs(summary.updates) do
					update.photo:setRawMetadata('title', update.title)
					update.photo:setRawMetadata('caption', update.description)
					summary.changes[update.key] = update.fingerprint
				end
			end, { timeout = 60 })

			Sync.save(summary.known, summary.changes)
		end
	end
end

LrTasks.startAsyncTask(function()
	LrFunctionContext.callWithContext('paphotoPull', function(context)
		local catalog = LrApplication.activeCatalog()
		local services = catalog:getPublishServices(_PLUGIN.id)

		if not services or #services == 0 then
			LrDialogs.message('paphoto', 'There is no paphoto publish service in this catalog yet. Add one under Publish Services in the Library module.', 'info')

			return
		end

		local progress = LrProgressScope { title = 'Checking paphoto for changes', functionContext = context }
		local summaries = {}

		for _, service in ipairs(services) do
			summaries[#summaries + 1] = pullService(service, catalog, progress)
		end

		progress:done()

		local toUpdate = 0
		local toRemove = 0
		local conflicts = {}
		local errors = {}

		for _, summary in ipairs(summaries) do
			if summary.error then
				errors[#errors + 1] = summary.service .. ': ' .. summary.error
			else
				toUpdate = toUpdate + #(summary.updates or {})
				toRemove = toRemove + #(summary.missingEntries or {})

				for _, title in ipairs(summary.conflicts) do
					conflicts[#conflicts + 1] = title
				end
			end
		end

		if #errors > 0 then
			LrDialogs.message('paphoto', table.concat(errors, '\n'), 'warning')

			return
		end

		local lines = {}

		if toUpdate > 0 then
			lines[#lines + 1] = string.format('%d photos have a new title or description on the website.', toUpdate)
		end

		if toRemove > 0 then
			lines[#lines + 1] = string.format('%d photos no longer exist on the website.', toRemove)
		end

		if #conflicts > 0 then
			local names = {}

			for index = 1, math.min(5, #conflicts) do
				names[#names + 1] = shorten(conflicts[index], 40)
			end

			lines[#lines + 1] = string.format(
				'%d photos were changed both here and on the website, and are left alone: %s%s',
				#conflicts,
				table.concat(names, ', '),
				#conflicts > 5 and ', …' or ''
			)
		end

		if toUpdate == 0 and toRemove == 0 then
			if #conflicts == 0 then
				lines[#lines + 1] = 'Lightroom and the website are in sync.'
			end

			for _, summary in ipairs(summaries) do
				if summary.known then
					Sync.save(summary.known, summary.changes)
				end
			end

			LrDialogs.message('paphoto', table.concat(lines, '\n'), 'info')

			return
		end

		if toUpdate > 0 then
			local answer = LrDialogs.confirm('Pull changes from paphoto', table.concat(lines, '\n') .. '\n\nCopy the website titles and descriptions into Lightroom?', 'Copy', 'Cancel')

			if answer == 'ok' then
				apply(catalog, summaries)
			end
		end

		if toRemove > 0 then
			local answer = LrDialogs.confirm(
				'Photos deleted from the website',
				string.format('%d published photos no longer exist on the website. Remove them from their published collections? The photos stay in your catalog.', toRemove),
				'Remove',
				'Keep'
			)

			if answer == 'ok' then
				for _, summary in ipairs(summaries) do
					for _, entry in ipairs(summary.missingEntries or {}) do
						catalog:withWriteAccessDo('Remove photos deleted from paphoto', function()
							entry.collection:removePhotos { entry.photo }
						end, { timeout = 60 })
					end
				end
			end
		end
	end)
end)
