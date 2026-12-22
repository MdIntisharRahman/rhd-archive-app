import { addNewFileMenuEntry, NewMenuEntryCategory } from '@nextcloud/files'
import bridgeIconSvg from '../img/app.svg?raw'

const PORTAL_ID = 'rhd-bridge-archive-modal-portal'
let activeApp = null

function cleanupPortal() {
	if (activeApp) {
		activeApp.unmount()
		activeApp = null
	}
	const existing = document.getElementById(PORTAL_ID)
	if (existing && existing.parentNode) {
		existing.parentNode.removeChild(existing)
	}
}

async function openBridgeArchiveModal(currentPath) {
	cleanupPortal()

	// Lazy-load Vue + modal component only when the user invokes "+ New -> New Bridge Archive Entry"
	// so zero modal DOM or CSS is injected into Nextcloud's Files top bar or global header on page load.
	const [{ createApp, h }, { default: BridgeArchiveModal }] = await Promise.all([
		import('vue'),
		import('./components/BridgeArchiveModal.vue'),
	])

	const container = document.createElement('div')
	container.id = PORTAL_ID
	document.body.appendChild(container)

	const app = createApp({
		render() {
			return h(BridgeArchiveModal, {
				currentPath: currentPath || '/',
				onClose() {
					cleanupPortal()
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
	category: NewMenuEntryCategory.CreateNew,
	order: 50,
	iconSvgInline: bridgeIconSvg,
	handler(context) {
		const path = context?.path || '/'
		openBridgeArchiveModal(path)
	},
})
