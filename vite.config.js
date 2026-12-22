import { createAppConfig } from '@nextcloud/vite-config'

export default createAppConfig(
	{
		main: 'src/main.js',
		search: 'src/search.js',
	},
	{
		extractLicenseInformation: false,
		inlineCSS: {
			relativeCSSInjection: true,
		},
	},
)
