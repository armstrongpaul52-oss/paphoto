-- Run with: luajit lightroom/tests/test_json.lua
package.path = 'lightroom/paphoto.lrplugin/?.lua;' .. package.path

local JSON = require 'JSON'

local failures = 0

local function check(name, actual, expected)
	if actual ~= expected then
		failures = failures + 1
		print(string.format('FAIL %s\n  expected: %s\n  actual:   %s', name, tostring(expected), tostring(actual)))
	end
end

-- Encoding
check('object', JSON.encode({ title = 'Heron', gallery_id = 3 }), '{"gallery_id":3,"title":"Heron"}')
check('escapes', JSON.encode({ a = 'He said "hi"\n\\' }), '{"a":"He said \\"hi\\"\\n\\\\"}')
check('control character', JSON.encode({ a = '\1' }), '{"a":"\\u0001"}')
check('empty string is kept', JSON.encode({ description = '' }), '{"description":""}')
check('boolean', JSON.encode({ ok = true }), '{"ok":true}')
check('array', JSON.encode({ 1, 2, 3 }), '[1,2,3]')
check('utf8 passes through', JSON.encode({ a = 'Café' }), '{"a":"Café"}')

-- Decoding
local data = JSON.decode('{"data":{"id":12,"title":"Caf\\u00e9 \\ud83e\\udd8c","description":null,"width":1200.5,"tags":["a","b"],"ok":true}}')

check('decoded', data ~= nil, true)
check('id', data.data.id, 12)
check('unicode escape', data.data.title, 'Café \240\159\166\140')
check('null becomes nil', data.data.description, nil)
check('float', data.data.width, 1200.5)
check('array', data.data.tags[2], 'b')
check('boolean', data.data.ok, true)

check('whitespace', JSON.decode('  [ 1 , 2 ]  ')[2], 2)
check('negative exponent', JSON.decode('-1.5e2'), -150)
check('empty array', #JSON.decode('[]'), 0)
check('empty object', next(JSON.decode('{}')), nil)
check('slash escape', JSON.decode('"a\\/b"'), 'a/b')

local _, err = JSON.decode('{"a":')
check('truncated input is an error', err ~= nil, true)

_, err = JSON.decode('{"a":1} extra')
check('trailing text is an error', err ~= nil, true)

_, err = JSON.decode('<html>Service Unavailable</html>')
check('html is an error', err ~= nil, true)

local roundTrip = JSON.decode(JSON.encode({ title = 'Quote " and \\ and \n newline', n = 5 }))
check('round trip', roundTrip.title, 'Quote " and \\ and \n newline')

if failures > 0 then
	print(failures .. ' failure(s)')
	os.exit(1)
end

print('JSON tests passed')
