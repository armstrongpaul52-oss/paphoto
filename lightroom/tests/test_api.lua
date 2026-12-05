-- Run with: luajit lightroom/tests/test_api.lua
-- Tests the plug-in's website client against a stand-in for Lightroom's HTTP library.
package.path = 'lightroom/paphoto.lrplugin/?.lua;' .. package.path

local calls = {}
local reply = { body = '{}', headers = { status = 200 } }

local LrHttp = {
	get = function(url, headers, timeout)
		calls[#calls + 1] = { kind = 'get', url = url, headers = headers }

		return reply.body, reply.headers
	end,
	post = function(url, body, headers, method, timeout)
		calls[#calls + 1] = { kind = 'post', url = url, body = body, headers = headers, method = method }

		return reply.body, reply.headers
	end,
	postMultipart = function(url, content, headers, timeout)
		calls[#calls + 1] = { kind = 'multipart', url = url, content = content, headers = headers }

		return reply.body, reply.headers
	end,
}

function import(name)
	assert(name == 'LrHttp', 'unexpected import ' .. name)

	return LrHttp
end

local API = require 'PaphotoAPI'

local failures = 0

local function check(name, actual, expected)
	if actual ~= expected then
		failures = failures + 1
		print(string.format('FAIL %s\n  expected: %s\n  actual:   %s', name, tostring(expected), tostring(actual)))
	end
end

local function header(call, field)
	for _, item in ipairs(call.headers) do
		if item.field == field then
			return item.value
		end
	end
end

local settings = { siteUrl = '  example.test/ ', token = ' abc123 ' }

-- Address and token handling
reply = { body = '{"user":"Paul"}', headers = { status = 200 } }
local ping = API.ping(settings)

check('ping ok', ping.ok, true)
check('ping data', ping.data.user, 'Paul')
check('address is cleaned up', calls[1].url, 'https://example.test/api/v1/ping')
check('bearer token', header(calls[1], 'Authorization'), 'Bearer abc123')
check('token header fallback', header(calls[1], 'X-Paphoto-Token'), 'abc123')
check('json accept header', header(calls[1], 'Accept'), 'application/json')

API.ping({ siteUrl = 'http://localhost:8000/api/v1', token = 't' })
check('a pasted api address is not doubled', calls[2].url, 'http://localhost:8000/api/v1/ping')

-- Errors
reply = { body = '{"message":"Unauthenticated."}', headers = { status = 401 } }
local denied = API.ping(settings)

check('401 is not ok', denied.ok, false)
check('401 message', denied.message:find('token was not accepted', 1, true) ~= nil, true)

reply = { body = '{"message":"The file field is required.","errors":{"file":["The file field is required."]}}', headers = { status = 422 } }
local invalid = API.updatePhoto(settings, 5, { title = '' })

check('422 message comes from the first error', invalid.message, 'The file field is required.')

reply = { body = '<html>Service Unavailable</html>', headers = { status = 503 } }
local unavailable = API.ping(settings)

check('503 with html is not ok', unavailable.ok, false)
check('503 status is kept', unavailable.status, 503)
check('503 message', unavailable.message, 'The website answered with status 503.')

reply = { body = nil, headers = { error = { name = 'cannotFindHost' } } }
local offline = API.ping(settings)

check('no response is not ok', offline.ok, false)
check('no response message', offline.message, 'The website could not be reached (cannotFindHost).')
check('no response has no status', offline.status, nil)

-- Updates and deletes go out as POST with the override header
calls = {}
reply = { body = '{"data":{"id":5}}', headers = { status = 200 } }
API.updatePhoto(settings, 5, { title = 'Heron', description = '', gallery_id = 2 })

check('update is a POST', calls[1].kind, 'post')
check('update url', calls[1].url, 'https://example.test/api/v1/photos/5')
check('update override', header(calls[1], 'X-HTTP-Method-Override'), 'PATCH')
check('update content type', header(calls[1], 'Content-Type'), 'application/json')
check('update body', calls[1].body, '{"description":"","gallery_id":2,"title":"Heron"}')

calls = {}
reply = { body = '', headers = { status = 204 } }
local deleted = API.deletePhoto(settings, 5)

check('delete ok', deleted.ok, true)
check('delete override', header(calls[1], 'X-HTTP-Method-Override'), 'DELETE')
check('delete has no body', calls[1].body, '')

-- Uploads
calls = {}
reply = { body = '{"data":{"id":9,"url":"https://example.test/galleries/wildlife"}}', headers = { status = 201 } }
local created = API.uploadPhoto(settings, 3, '/tmp/IMG_0001.jpg', 'IMG_0001.jpg', 'Heron', '')

check('upload ok', created.ok, true)
check('upload id', created.data.data.id, 9)
check('upload is multipart', calls[1].kind, 'multipart')
check('upload url', calls[1].url, 'https://example.test/api/v1/photos')
check('gallery field', calls[1].content[1].value, '3')
check('title field', calls[1].content[2].value, 'Heron')
check('token is sent as a form field', calls[1].content[3].value, 'abc123')
check('empty description is not sent', #calls[1].content, 4)
check('file field', calls[1].content[4].filePath, '/tmp/IMG_0001.jpg')
check('file name', calls[1].content[4].fileName, 'IMG_0001.jpg')

calls = {}
API.replaceFile(settings, 9, '/tmp/IMG_0001.jpg', 'IMG_0001.jpg')
check('replace url', calls[1].url, 'https://example.test/api/v1/photos/9/file')

-- Looking up photos in chunks
calls = {}
local ids = {}

for i = 1, 120 do
	ids[i] = tostring(i)
end

reply = { body = '{"data":[{"id":1,"title":"One"},{"id":2,"title":"Two"}]}', headers = { status = 200 } }
local ok, found = API.findPhotos(settings, ids)

check('lookup ok', ok, true)
check('lookup is split into chunks', #calls, 3)
check('lookup finds photos by id', found['2'].title, 'Two')
check('lookup chunk size', calls[1].url:find('per_page=50&ids=1,2,', 1, true) ~= nil, true)

reply = { body = '{"message":"Server Error"}', headers = { status = 500 } }
local failed, message = API.findPhotos(settings, { '1' })

check('lookup failure', failed, false)
check('lookup failure message', message, 'Server Error')

-- Galleries and passwords
calls = {}
reply = { body = '{"data":{"id":7,"protected":true}}', headers = { status = 201 } }
local created = API.createGallery(settings, { name = 'Weddings', code = 'WED', password = 'secret-pass' })

check('create gallery ok', created.ok, true)
check('create gallery id', created.data.data.id, 7)
check('create gallery url', calls[1].url, 'https://example.test/api/v1/galleries')
check('create gallery method', header(calls[1], 'X-HTTP-Method-Override'), 'POST')
check('create gallery sends the password', calls[1].body:find('"password":"secret-pass"', 1, true) ~= nil, true)

calls = {}
reply = { body = '{"data":{"id":7,"protected":false}}', headers = { status = 200 } }
local removed = API.updateGallery(settings, 7, { remove_password = true })

check('remove password ok', removed.ok, true)
check('update gallery url', calls[1].url, 'https://example.test/api/v1/galleries/7')
check('update gallery method', header(calls[1], 'X-HTTP-Method-Override'), 'PATCH')
check('remove password body', calls[1].body, '{"remove_password":true}')

reply = { body = '{"message":"The code has already been taken.","errors":{"code":["The code has already been taken."]}}', headers = { status = 422 } }
local taken = API.createGallery(settings, { name = 'X', code = 'WED' })

check('taken code is not ok', taken.ok, false)
check('taken code message', taken.message, 'The code has already been taken.')

-- Passwords only travel over https (or a local address)
check('https is secure', API.isSecure({ siteUrl = 'https://example.com' }), true)
check('a bare address becomes https', API.isSecure({ siteUrl = 'example.com' }), true)
check('http is not secure', API.isSecure({ siteUrl = 'http://example.com' }), false)
check('http localhost is allowed', API.isSecure({ siteUrl = 'http://localhost:8000' }), true)
check('http .test is allowed', API.isSecure({ siteUrl = 'http://paphoto.test' }), true)
check('http lookalike is not allowed', API.isSecure({ siteUrl = 'http://evil.test.example.com' }), false)

if failures > 0 then
	print(failures .. ' failure(s)')
	os.exit(1)
end

print('API client tests passed')
