import { createApp } from 'vue'
import ArchiveSearchView from './components/ArchiveSearchView.vue'

const mountEl = document.getElementById('rhd-bridge-archive-search-root')
if (mountEl) {
	createApp(ArchiveSearchView).mount(mountEl)
}
