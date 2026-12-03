-- What Lightroom and the website have in common: the title and description of a photo.
--
-- After each publish or pull the plug-in remembers a fingerprint of the title and
-- description the two sides agreed on. Later it can tell an edit made on the
-- website (Lightroom still matches the fingerprint) from an edit made in Lightroom
-- (the website still matches it), and a change on both sides is a conflict.

local LrMD5 = import 'LrMD5'
local LrPathUtils = import 'LrPathUtils'
local LrPrefs = import 'LrPrefs'

local Sync = {}

local function trim(value)
	return ((value or ''):gsub('^%s+', ''):gsub('%s+$', ''))
end

-- Lightroom may have no title: the website then needs one, so the file name is used.
function Sync.titleFor(photo)
	local title = trim(photo:getFormattedMetadata('title'))

	if title ~= '' then
		return title
	end

	local fileName = photo:getFormattedMetadata('fileName') or ''
	local name = trim((LrPathUtils.removeExtension(fileName):gsub('[_%-]+', ' ')))

	return name ~= '' and name or 'Untitled'
end

function Sync.descriptionFor(photo)
	return trim(photo:getFormattedMetadata('caption'))
end

function Sync.fingerprint(title, description)
	return LrMD5.digest(trim(title) .. '\0' .. trim(description))
end

local function keyFor(siteUrl, photoId)
	return trim(siteUrl):gsub('/+$', '') .. '#' .. tostring(photoId)
end

function Sync.load()
	return LrPrefs.prefsForPlugin().fingerprints or {}
end

-- Saves the fingerprints in one go. changes maps a key from Sync.key() to a fingerprint, or false to forget it.
function Sync.save(known, changes)
	for key, value in pairs(changes) do
		known[key] = value or nil
	end

	LrPrefs.prefsForPlugin().fingerprints = known
end

Sync.key = keyFor

return Sync
