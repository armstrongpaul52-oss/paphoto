-- Talks to the paphoto website's /api/v1 endpoints. Every function must run inside a
-- Lightroom task (the publish service callbacks and LrTasks.startAsyncTask both do).
--
-- Each function returns a result table:
--   ok      true when the website answered with a 2xx status
--   status  the HTTP status, or nil when the website could not be reached
--   data    the decoded JSON body, when there was one
--   message a readable explanation, set when ok is false

local LrHttp = import 'LrHttp'

local JSON = require 'JSON'

local API = {}

-- Photos are looked up this many at a time so the address stays short.
local LOOKUP_CHUNK = 50

local function trim(value)
	return ((value or ''):gsub('^%s+', ''):gsub('%s+$', ''))
end

local function baseUrl(settings)
	local site = trim(settings.siteUrl):gsub('/+$', ''):gsub('/api/v1$', '')

	if site ~= '' and not site:find('^https?://') then
		site = 'https://' .. site
	end

	return site .. '/api/v1'
end

local function headers(settings, extra)
	local list = {
		{ field = 'Authorization', value = 'Bearer ' .. trim(settings.token) },
		-- The same token again, in case a proxy or Lightroom drops the Authorization header.
		{ field = 'X-Paphoto-Token', value = trim(settings.token) },
		{ field = 'Accept', value = 'application/json' },
	}

	for _, header in ipairs(extra or {}) do
		list[#list + 1] = header
	end

	return list
end

-- The first validation message of each failed field, or the error message of the website.
local function explain(status, data)
	if status == 401 then
		local reason = type(data) == 'table' and data.reason or nil

		if reason == 'no_token_received' then
			return 'The website received no token at all, so the login header was lost on the way.'
		elseif reason == 'token_not_recognised' then
			return 'The website received the token but does not recognise it. Create a new one under Settings > API tokens on that site.'
		end

		return 'The token was not accepted. Create a new one under Settings > API tokens.'
	elseif status == 403 then
		return 'The token belongs to a user who is not an admin.'
	elseif status == 404 then
		return 'Not found on the website.'
	end

	if type(data) == 'table' then
		if type(data.errors) == 'table' then
			local messages = {}

			for _, list in pairs(data.errors) do
				if type(list) == 'table' and list[1] then
					messages[#messages + 1] = tostring(list[1])
				end
			end

			table.sort(messages)

			if #messages > 0 then
				return table.concat(messages, ' ')
			end
		end

		if type(data.message) == 'string' and data.message ~= '' then
			return data.message
		end
	end

	return string.format('The website answered with status %s.', tostring(status))
end

-- Describes what was sent, without revealing the token: the address and the token's shape.
local function describeRequest(settings)
	local token = trim(settings.token)
	local prefix = token:match('^(%d+)|')
	local shape

	if token == '' then
		shape = 'no token at all'
	elseif not prefix then
		shape = string.format('a token of %d characters without the "number|" start (it looks incomplete)', #token)
	else
		shape = string.format('a token of %d characters starting "%s|"', #token, prefix)
	end

	return string.format('Sent to %s with %s.', baseUrl(settings), shape)
end

local function result(settings, body, responseHeaders)
	local status = responseHeaders and tonumber(responseHeaders.status)

	if not status or status == 0 then
		local reason = responseHeaders and responseHeaders.error and responseHeaders.error.name

		return {
			ok = false,
			message = 'The website could not be reached' .. (reason and (' (' .. tostring(reason) .. ')') or '') .. '.',
		}
	end

	local data = nil

	if body and body ~= '' then
		data = JSON.decode(body)
	end

	if status >= 200 and status < 300 then
		return { ok = true, status = status, data = data }
	end

	local message = explain(status, data)

	if status == 401 then
		message = message .. ' ' .. describeRequest(settings)
	end

	return { ok = false, status = status, data = data, message = message }
end

local function get(settings, path)
	return result(settings, LrHttp.get(baseUrl(settings) .. path, headers(settings), 60))
end

-- Lightroom's HTTP calls are only sure to support GET and POST, so updates and
-- deletes are sent as POST with the method override header Laravel understands.
local function send(settings, method, path, body)
	local extra = { { field = 'X-HTTP-Method-Override', value = method } }

	if body ~= nil then
		extra[#extra + 1] = { field = 'Content-Type', value = 'application/json' }
	end

	return result(settings, LrHttp.post(baseUrl(settings) .. path, body ~= nil and JSON.encode(body) or '', headers(settings, extra), 'POST', 60))
end

local function multipart(settings, path, fields, filePath, fileName)
	local content = {}

	for _, field in ipairs(fields) do
		content[#content + 1] = { name = field[1], value = field[2] }
	end

	-- The token also travels in the form body, which the website accepts as a fallback.
	content[#content + 1] = { name = 'access_token', value = trim(settings.token) }

	content[#content + 1] = {
		name = 'file',
		fileName = fileName,
		filePath = filePath,
		contentType = 'image/jpeg',
	}

	return result(settings, LrHttp.postMultipart(baseUrl(settings) .. path, content, headers(settings), 900))
end

function API.ping(settings)
	return get(settings, '/ping')
end

function API.galleries(settings)
	return get(settings, '/galleries')
end

-- Passwords may only travel over an encrypted connection. Plain http is accepted for
-- the computer itself and for local development addresses (localhost, 127.0.0.1, *.test).
function API.isSecure(settings)
	local url = baseUrl(settings):lower()

	if url:find('^https://') then
		return true
	end

	local host = url:match('^http://([^/:]+)')

	return host ~= nil and (host == 'localhost' or host == '127.0.0.1' or host:find('%.test$') ~= nil or host:find('%.localhost$') ~= nil)
end

-- Creates a gallery. fields: name, code, and optionally description and password.
-- A gallery with a password is a client gallery, one without is public.
function API.createGallery(settings, fields)
	return send(settings, 'POST', '/galleries', fields)
end

-- Edits a gallery. fields: any of name, description, password (replaces the password)
-- and remove_password = true (removes it and makes the gallery public).
function API.updateGallery(settings, galleryId, fields)
	return send(settings, 'PATCH', '/galleries/' .. tostring(galleryId), fields)
end

-- Adds a new image. Title and description are optional.
function API.uploadPhoto(settings, galleryId, filePath, fileName, title, description)
	local fields = { { 'gallery_id', tostring(galleryId) } }

	if title and title ~= '' then
		fields[#fields + 1] = { 'title', title }
	end

	if description and description ~= '' then
		fields[#fields + 1] = { 'description', description }
	end

	return multipart(settings, '/photos', fields, filePath, fileName)
end

-- Swaps the image of a photo that is already on the website.
function API.replaceFile(settings, photoId, filePath, fileName)
	return multipart(settings, '/photos/' .. tostring(photoId) .. '/file', {}, filePath, fileName)
end

-- fields: any of title, description, gallery_id, taken_at. Send '' to clear the description.
function API.updatePhoto(settings, photoId, fields)
	return send(settings, 'PATCH', '/photos/' .. tostring(photoId), fields)
end

function API.deletePhoto(settings, photoId)
	return send(settings, 'DELETE', '/photos/' .. tostring(photoId))
end

-- Looks up photos by id. Returns ok and a table of photo id (as a string) to photo.
-- Photos that no longer exist on the website are simply missing from the table.
function API.findPhotos(settings, ids)
	local found = {}
	local index = 1

	while index <= #ids do
		local chunk = {}

		for i = index, math.min(index + LOOKUP_CHUNK - 1, #ids) do
			chunk[#chunk + 1] = tostring(ids[i])
		end

		local response = get(settings, '/photos?per_page=' .. #chunk .. '&ids=' .. table.concat(chunk, ','))

		if not response.ok then
			return false, response.message
		end

		for _, photo in ipairs((response.data and response.data.data) or {}) do
			found[tostring(photo.id)] = photo
		end

		index = index + LOOKUP_CHUNK
	end

	return true, found
end

return API
