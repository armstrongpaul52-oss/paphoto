return {
	LrSdkVersion = 10.0,
	LrSdkMinimumVersion = 6.0,

	LrToolkitIdentifier = 'com.paphoto.lightroom.publish',
	LrPluginName = 'paphoto',
	LrPluginInfoUrl = 'https://github.com/',

	-- A publish service: the website shows up under "Publish Services" in the Library module.
	LrExportServiceProvider = {
		title = 'paphoto',
		file = 'PaphotoPublishServiceProvider.lua',
	},

	-- Brings title and description edits made on the website back into Lightroom.
	LrLibraryMenuItems = {
		{
			title = 'Pull changes from paphoto',
			file = 'PullFromSite.lua',
		},
	},

	VERSION = { major = 1, minor = 0, revision = 0, build = 1 },
}
