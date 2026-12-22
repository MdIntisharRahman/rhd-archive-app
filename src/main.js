import { createApp, h } from 'vue'
import { addNewFileMenuEntry } from '@nextcloud/files'
import BridgeArchiveModal from './components/BridgeArchiveModal.vue'
import bridgeIconSvg from '../img/app.svg?raw'

const PORTAL_ID = 'rhd-bridge-archive-modal-portal'
let activeApp = null

function openBridgeArchiveModal(currentPath) {
	// Tear down any previous instance
	if (activeApp) {
		activeApp.unmount()
		activeApp = null
	}

	let container = document.getElementById(PORTAL_ID)
	if (!container) {
		container = document.createElement('div')
		container.id = PORTAL_ID
		document.body.appendChild(container)
	}

	const app = createApp({
		render() {
			return h(BridgeArchiveModal, {
				currentPath: currentPath || '/',
				onClose() {
					app.unmount()
					if (activeApp === app) {
						activeApp = null
					}
				},
			})
		},
	})

	activeApp = app
	app.mount(container)
}

addNewFileMenuEntry({
	id: 'rhd-bridge-archive-new',
	displayName: 'New Bridge Archive Entry',
	iconSvgInline: bridgeIconSvg,
	handler(context) {
		const path = context?.path || '/'
		openBridgeArchiveModal(path)
	},
})
