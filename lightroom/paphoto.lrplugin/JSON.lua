-- A small JSON encoder and decoder. Lightroom's Lua has no JSON support of its own.
--
-- decode() turns JSON null into nil. encode() turns nil values into nothing, so
-- send an empty string to clear a text field on the website.

local JSON = {}

local escapes = {
	['"'] = '\\"',
	['\\'] = '\\\\',
	['\b'] = '\\b',
	['\f'] = '\\f',
	['\n'] = '\\n',
	['\r'] = '\\r',
	['\t'] = '\\t',
}

local function encodeString(value)
	local escaped = value:gsub('[%c"\\]', function(char)
		return escapes[char] or string.format('\\u%04x', char:byte())
	end)

	return '"' .. escaped .. '"'
end

local function isArray(value)
	local count = 0

	for _ in pairs(value) do
		count = count + 1
	end

	return count > 0 and count == #value
end

local function encodeValue(value)
	local kind = type(value)

	if kind == 'string' then
		return encodeString(value)
	elseif kind == 'number' then
		return string.format('%.14g', value)
	elseif kind == 'boolean' then
		return value and 'true' or 'false'
	elseif kind == 'table' then
		local parts = {}

		if isArray(value) then
			for _, item in ipairs(value) do
				parts[#parts + 1] = encodeValue(item)
			end

			return '[' .. table.concat(parts, ',') .. ']'
		end

		local keys = {}

		for key in pairs(value) do
			keys[#keys + 1] = tostring(key)
		end

		table.sort(keys)

		for _, key in ipairs(keys) do
			parts[#parts + 1] = encodeString(key) .. ':' .. encodeValue(value[key])
		end

		return '{' .. table.concat(parts, ',') .. '}'
	end

	return 'null'
end

function JSON.encode(value)
	return encodeValue(value)
end

local function fail(message, position)
	error(string.format('%s at position %d', message, position), 0)
end

local function skipSpace(text, position)
	return text:find('[^ \t\r\n]', position) or (#text + 1)
end

local function utf8Char(code)
	if code < 0x80 then
		return string.char(code)
	elseif code < 0x800 then
		return string.char(0xC0 + math.floor(code / 0x40), 0x80 + code % 0x40)
	elseif code < 0x10000 then
		return string.char(
			0xE0 + math.floor(code / 0x1000),
			0x80 + math.floor(code / 0x40) % 0x40,
			0x80 + code % 0x40
		)
	end

	return string.char(
		0xF0 + math.floor(code / 0x40000),
		0x80 + math.floor(code / 0x1000) % 0x40,
		0x80 + math.floor(code / 0x40) % 0x40,
		0x80 + code % 0x40
	)
end

local simpleEscapes = {
	['"'] = '"',
	['\\'] = '\\',
	['/'] = '/',
	b = '\b',
	f = '\f',
	n = '\n',
	r = '\r',
	t = '\t',
}

local function parseString(text, position)
	local out = {}
	local index = position + 1

	while true do
		local stop = text:find('["\\]', index)

		if not stop then
			fail('Unterminated string', position)
		end

		out[#out + 1] = text:sub(index, stop - 1)

		if text:sub(stop, stop) == '"' then
			return table.concat(out), stop + 1
		end

		local escape = text:sub(stop + 1, stop + 1)

		if escape == 'u' then
			local hex = text:match('^%x%x%x%x', stop + 2)

			if not hex then
				fail('Invalid unicode escape', stop)
			end

			local code = tonumber(hex, 16)
			local nextIndex = stop + 6

			if code >= 0xD800 and code <= 0xDBFF then
				local low = text:match('^\\u(%x%x%x%x)', nextIndex)
				local lowCode = low and tonumber(low, 16)

				if lowCode and lowCode >= 0xDC00 and lowCode <= 0xDFFF then
					code = 0x10000 + (code - 0xD800) * 0x400 + (lowCode - 0xDC00)
					nextIndex = nextIndex + 6
				end
			end

			out[#out + 1] = utf8Char(code)
			index = nextIndex
		else
			local char = simpleEscapes[escape]

			if not char then
				fail('Invalid escape', stop)
			end

			out[#out + 1] = char
			index = stop + 2
		end
	end
end

local parseValue

local function parseArray(text, position)
	local result = {}
	local index = skipSpace(text, position + 1)
	local count = 0

	if text:sub(index, index) == ']' then
		return result, index + 1
	end

	while true do
		local value
		value, index = parseValue(text, index)
		count = count + 1
		result[count] = value
		index = skipSpace(text, index)

		local char = text:sub(index, index)

		if char == ']' then
			return result, index + 1
		elseif char ~= ',' then
			fail('Expected , or ]', index)
		end

		index = index + 1
	end
end

local function parseObject(text, position)
	local result = {}
	local index = skipSpace(text, position + 1)

	if text:sub(index, index) == '}' then
		return result, index + 1
	end

	while true do
		index = skipSpace(text, index)

		if text:sub(index, index) ~= '"' then
			fail('Expected a string key', index)
		end

		local key
		key, index = parseString(text, index)
		index = skipSpace(text, index)

		if text:sub(index, index) ~= ':' then
			fail('Expected :', index)
		end

		local value
		value, index = parseValue(text, index + 1)
		result[key] = value
		index = skipSpace(text, index)

		local char = text:sub(index, index)

		if char == '}' then
			return result, index + 1
		elseif char ~= ',' then
			fail('Expected , or }', index)
		end

		index = index + 1
	end
end

parseValue = function(text, position)
	local index = skipSpace(text, position)
	local char = text:sub(index, index)

	if char == '{' then
		return parseObject(text, index)
	elseif char == '[' then
		return parseArray(text, index)
	elseif char == '"' then
		return parseString(text, index)
	elseif text:sub(index, index + 3) == 'true' then
		return true, index + 4
	elseif text:sub(index, index + 4) == 'false' then
		return false, index + 5
	elseif text:sub(index, index + 3) == 'null' then
		return nil, index + 4
	end

	local number = text:match('^-?%d+%.?%d*[eE]?[+-]?%d*', index)

	if number and number ~= '' then
		return tonumber(number), index + #number
	end

	fail('Unexpected character', index)
end

-- Returns the decoded value, or nil and an error message when the text is not valid JSON.
function JSON.decode(text)
	if type(text) ~= 'string' then
		return nil, 'Nothing to decode'
	end

	local ok, value, position = pcall(parseValue, text, 1)

	if not ok then
		return nil, value
	end

	if skipSpace(text, position) <= #text then
		return nil, 'Unexpected text after the JSON value'
	end

	return value
end

return JSON
