<template>
	<div class="rhd-search-page">
		<header class="rhd-page-header">
			<div class="rhd-header-title-group">
				<h1>RHD Bridge Design Archive Search</h1>
				<p class="rhd-header-scope">
					<span v-if="hasExecutiveMount" class="rhd-scope-tag">
						Executive Scope: All Divisions ({{ allowedRoots.length }} roots)
					</span>
					<span v-else-if="allowedRoots.length > 0" class="rhd-scope-tag">
						Division Scope: {{ allowedRoots.map((r) => r.canonical).join(', ') }}
					</span>
					<span v-else class="rhd-scope-tag rhd-scope-tag--warn">
						No Archive Mount Assigned
					</span>
				</p>
			</div>

			<div class="rhd-header-actions">
				<button
					type="button"
					class="rhd-toolbar-btn rhd-toolbar-btn--teal"
					:disabled="syncing || loading"
					@click="syncArchiveIndex"
				>
					{{ syncing ? 'Syncing Index...' : 'Sync Archive Index' }}
				</button>
				<button
					v-if="isAdmin"
					type="button"
					class="rhd-toolbar-btn rhd-toolbar-btn--amber"
					@click="showAdminModal = true"
				>
					Manage Catalog (Admin)
				</button>
				<button
					type="button"
					class="rhd-toolbar-btn rhd-toolbar-btn--sky"
					:disabled="loading || total === 0"
					@click="downloadCsv"
				>
					Download CSV
				</button>
			</div>
		</header>

		<!-- Filter Criteria Section -->
		<section class="rhd-filter-section">
			<form @submit.prevent="runSearch(1)">
				<ArchiveCriteriaFields
					v-model="filters"
					:catalog="catalog"
					:root-options="allowedRoots"
					mode="search"
					@reset="resetFilters"
				/>
			</form>
		</section>

		<!-- Results Section -->
		<section class="rhd-results-section">
			<div class="rhd-results-meta">
				<span v-if="loading">Searching archive records...</span>
				<span v-else>
					Showing <strong>{{ items.length }}</strong> of <strong>{{ total }}</strong> matching archive entries
				</span>
			</div>

			<div v-if="errorMsg" class="rhd-error-box">{{ errorMsg }}</div>

			<div v-else-if="!loading && items.length === 0" class="rhd-empty-state">
				No archive entries match your current filter criteria.
			</div>

			<div v-else class="rhd-table-wrap">
				<table class="rhd-results-table">
					<thead>
						<tr>
							<th>Work Mode / Project</th>
							<th>Road Hierarchy</th>
							<th>Road &amp; Chainage</th>
							<th>Type &amp; Phase</th>
							<th>Year</th>
							<th>Drawing / Note No.</th>
							<th>GPS (E, N)</th>
							<th>Actions</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="row in items" :key="row.id">
							<td>
								<div class="rhd-cell-primary">
									{{ row.work_mode === 'project' ? 'Project Work' : 'Zonal Demand' }} @ {{ row.archive_root }}

									<!-- <span
										class="rhd-mode-badge"
										:class="row.work_mode === 'project' ? 'rhd-mode-badge--project' : 'rhd-mode-badge--zonal'"
									>
										{{ row.work_mode === 'project' ? 'Project Work' : 'Zonal Demand' }}
									</span>
									<span class="rhd-root-chip">{{ row.archive_root }}</span> -->
								</div>
								<div v-if="row.project_name || row.package_no" class="rhd-cell-sub">
									{{ row.project_name || '—' }}
									<span v-if="row.package_no"> / {{ row.package_no }}</span>
								</div>
							</td>

							<td>
								<div class="rhd-cell-primary">{{ row.road_zone }}</div>
								<div class="rhd-cell-sub">{{ row.road_circle }} / {{ row.road_division }}</div>
							</td>

							<td>
								<div class="rhd-cell-primary">
									<strong>{{ row.road_code }}</strong> @ <strong>{{ row.chainage }}</strong>
								</div>
							</td>

							<td>
								<div class="rhd-cell-primary">{{ row.structure_type }}</div>
								<div v-if="row.struct_name" class="rhd-cell-sub">{{ row.struct_name }}</div>
								<div class="rhd-cell-sub">
									{{ row.phase_number ? `Phase ${row.phase_number}` : 'Base Entry' }}
								</div>
							</td>

							<td>{{ row.entry_year || '—' }}</td>

							<td>
								<div class="rhd-cell-primary">{{ row.drawing_no || '—' }}</div>
								<div v-if="row.note_no" class="rhd-cell-sub">Note: {{ row.note_no }}</div>
							</td>

							<td>
								<span v-if="row.gps_easting || row.gps_northing">
									{{ row.gps_easting || '—' }}, {{ row.gps_northing || '—' }}
								</span>
								<span v-else>—</span>
							</td>

							<td>
								<div v-if="row.folder_url" class="rhd-row-actions">
									<a :href="row.folder_url" class="rhd-action-btn rhd-action-btn--primary">
										Open Folder
									</a>
									<a
										:href="row.folder_url"
										target="_blank"
										rel="noopener noreferrer"
										class="rhd-action-btn"
									>
										Open in New Tab
									</a>
									<!-- <a
										v-if="row.document_folder_urls?.scanned_drawings"
										:href="row.document_folder_urls.scanned_drawings"
										target="_blank"
										rel="noopener noreferrer"
										class="rhd-action-pill rhd-action-pill--sky"
										title="Open Scanned Drawings in New Tab"
									>
										Drawings
									</a>
									<a
										v-if="row.document_folder_urls?.cad"
										:href="row.document_folder_urls.cad"
										target="_blank"
										rel="noopener noreferrer"
										class="rhd-action-pill rhd-action-pill--teal"
										title="Open CAD in New Tab"
									>
										CAD
									</a>
									<a
										v-if="row.document_folder_urls?.borelogs_geotech"
										:href="row.document_folder_urls.borelogs_geotech"
										target="_blank"
										rel="noopener noreferrer"
										class="rhd-action-pill rhd-action-pill--amber"
										title="Open Borelogs and Geotechnical in New Tab"
									>
										Geotech
									</a>
									<a
										v-if="row.document_folder_urls?.analysis_files"
										:href="row.document_folder_urls.analysis_files"
										target="_blank"
										rel="noopener noreferrer"
										class="rhd-action-pill rhd-action-pill--mint"
										title="Open Analysis Files in New Tab"
									>
										Analysis
									</a>
									<a
										v-if="row.correspondence_url"
										:href="row.correspondence_url"
										target="_blank"
										rel="noopener noreferrer"
										class="rhd-action-pill rhd-action-pill--rose"
										title="Open Official Correspondence in New Tab"
									>
										Correspondence
									</a> -->
								</div>
								<span v-else class="rhd-cell-sub">Unavailable</span>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Pagination -->
			<div v-if="totalPages > 1" class="rhd-pagination">
				<NcButton
					type="secondary"
					:disabled="page <= 1 || loading"
					@click="runSearch(page - 1)"
				>
					Previous
				</NcButton>
				<span class="rhd-page-indicator">
					Page {{ page }} of {{ totalPages }}
				</span>
				<NcButton
					type="secondary"
					:disabled="page >= totalPages || loading"
					@click="runSearch(page + 1)"
				>
					Next
				</NcButton>
			</div>
		</section>

		<AdminCatalogModal
			v-if="showAdminModal && isAdmin"
			:catalog="catalog"
			@close="showAdminModal = false"
			@updated="loadCatalog"
		/>
	</div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import ArchiveCriteriaFields from './ArchiveCriteriaFields.vue'
import AdminCatalogModal from './AdminCatalogModal.vue'

const emptyFilters = () => ({
	q: '',
	archive_root: '',
	work_mode: '',
	project_name: '',
	package_no: '',
	road_zone: '',
	road_circle: '',
	road_division: '',
	road_class: '',
	road_number: '',
	chainage_km: '',
	chainage_m: '',
	structure_type: '',
	phase_number: '',
	gps_easting: '',
	gps_northing: '',
	entry_year: '',
	drawing_no: '',
	note_no: '',
	struct_name: '',
})

const filters = ref(emptyFilters())
const catalog = ref({ zones: [], roads: [], dropdowns: {} })
const isAdmin = ref(false)
const showAdminModal = ref(false)

const items = ref([])
const total = ref(0)
const page = ref(1)
const limit = ref(50)
const totalPages = ref(1)
const allowedRoots = ref([])
const hasExecutiveMount = ref(false)

const loading = ref(false)
const syncing = ref(false)
const errorMsg = ref('')

const buildQueryParams = (targetPage = null) => {
	const params = {}
	for (const [k, v] of Object.entries(filters.value)) {
		if (v !== '' && v !== null && v !== undefined) {
			params[k] = v
		}
	}
	if (targetPage !== null) {
		params.page = targetPage
		params.limit = limit.value
	}
	return params
}

const loadCatalog = async () => {
	try {
		const res = await axios.get(generateUrl('/apps/rhd_bridge_archive_entry_app/api/catalog'))
		catalog.value = res.data || { zones: [], roads: [], dropdowns: {} }
		isAdmin.value = Boolean(res.data?.is_admin)
	} catch (err) {
		errorMsg.value = err?.response?.data?.message || err?.message || 'Failed to load RHD catalog.'
	}
}

const runSearch = async (targetPage = 1) => {
	loading.value = true
	errorMsg.value = ''
	try {
		const res = await axios.get(generateUrl('/apps/rhd_bridge_archive_entry_app/api/search'), {
			params: buildQueryParams(targetPage),
		})
		const data = res.data || {}
		items.value = data.items || []
		total.value = Number(data.total || 0)
		page.value = Number(data.page || targetPage)
		totalPages.value = Number(data.total_pages || 1)
		allowedRoots.value = data.allowed_roots || []
		hasExecutiveMount.value = Boolean(data.has_executive_mount)
	} catch (err) {
		errorMsg.value = err?.response?.data?.message || err?.message || 'Archive search failed.'
	} finally {
		loading.value = false
	}
}

const resetFilters = () => {
	filters.value = emptyFilters()
	runSearch(1)
}

const syncArchiveIndex = async () => {
	syncing.value = true
	errorMsg.value = ''
	try {
		const res = await axios.post(generateUrl('/apps/rhd_bridge_archive_entry_app/api/sync'))
		const count = Number(res.data?.indexed || 0)
		showSuccess(`Archive index synced: ${count} folder(s) indexed.`)
		await runSearch(1)
	} catch (err) {
		errorMsg.value = err?.response?.data?.message || err?.message || 'Failed to sync archive index.'
	} finally {
		syncing.value = false
	}
}

const downloadCsv = () => {
	const params = new URLSearchParams(buildQueryParams(null))
	const base = generateUrl('/apps/rhd_bridge_archive_entry_app/api/export')
	const url = params.toString() ? `${base}?${params.toString()}` : base
	window.location.assign(url)
}

onMounted(async () => {
	await loadCatalog()
	await runSearch(1)
})
</script>

<style scoped>
.rhd-search-page {
	width: 100%;
	max-width: 1560px;
	margin: 0 auto;
	padding: 24px 28px 64px;
	display: flex;
	flex-direction: column;
	gap: 24px;
	box-sizing: border-box;
	background: #f8fafc;
	color: #0f172a;
	color-scheme: light;
}

.rhd-page-header {
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	gap: 16px;
	flex-wrap: wrap;
	padding-bottom: 16px;
	border-bottom: 1px solid #cbd5e1;
}

.rhd-header-title-group h1 {
	margin: 0 0 6px;
	font-size: 22px;
	font-weight: 700;
	color: #0f172a;
}

.rhd-header-scope {
	margin: 0;
}

.rhd-scope-tag {
	display: inline-block;
	/* padding: 4px 12px; */
	border-radius: 0;
	font-size: 17px;
	font-weight: 600;
	/* background: #ccfbf1; */
	color: #115e59;
	/* border: 1px solid #99f6e4; */
}

.rhd-scope-tag--warn {
	background: #fef3c7;
	color: #92400e;
	border: 1px solid #fde68a;
}

.rhd-header-actions {
	display: flex;
	gap: 10px;
	align-items: center;
	flex-wrap: wrap;
}

.rhd-toolbar-btn {
	height: 38px;
	padding: 0 16px;
	border-radius: 0;
	font-size: 13px;
	font-weight: 600;
	cursor: pointer;
	background: #ffffff;
	border: 1px solid #cbd5e1;
	color: #0f172a;
	transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.rhd-toolbar-btn:disabled {
	opacity: 0.5;
	cursor: not-allowed;
}

.rhd-toolbar-btn--teal {
	border-color: #5eead4;
	color: #0f766e;
	background: #f0fdfa;
}

.rhd-toolbar-btn--teal:hover:not(:disabled) {
	background: #ccfbf1;
	border-color: #14b8a6;
	color: #115e59;
}

.rhd-toolbar-btn--amber {
	border-color: #fcd34d;
	color: #92400e;
	background: #fffbeb;
}

.rhd-toolbar-btn--amber:hover:not(:disabled) {
	background: #fef3c7;
	border-color: #f59e0b;
	color: #78350f;
}

.rhd-toolbar-btn--sky {
	border-color: #7dd3fc;
	color: #0369a1;
	background: #f0f9ff;
}

.rhd-toolbar-btn--sky:hover:not(:disabled) {
	background: #e0f2fe;
	border-color: #0284c7;
	color: #0c4a6e;
}

.rhd-filter-section {
	padding: 22px 24px;
	background: #f1f5f9;
	border: 1px solid #cbd5e1;
	border-radius: 8px;
}

.rhd-results-section {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.rhd-results-meta {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.rhd-table-wrap {
	width: 100%;
	overflow-x: auto;
	border: 1px solid #cbd5e1;
	border-radius: 8px;
	background: #ffffff;
}

.rhd-results-table {
	width: 100%;
	border-collapse: collapse;
	font-size: 13px;
	color: #0f172a;
}

.rhd-results-table th,
.rhd-results-table td {
	text-align: left;
	padding: 10px 12px;
	border-bottom: 1px solid #e2e8f0;
	vertical-align: top;
}

.rhd-results-table th {
	font-weight: 600;
	color: #334155;
	background: #f1f5f9;
	white-space: nowrap;
}

.rhd-results-table tbody tr:hover {
	background: #f8fafc;
}

.rhd-cell-primary {
	font-weight: 500;
	color: #0f172a;
	display: flex;
	align-items: center;
	gap: 6px;
	flex-wrap: wrap;
}

.rhd-cell-sub {
	font-size: 12px;
	color: #475569;
	margin-top: 2px;
}

.rhd-mode-badge {
	display: inline-block;
	padding: 3px 9px;
	border-radius: 0;
	font-size: 11px;
	font-weight: 600;
	background: transparent;
	/* border: 1px solid transparent; */
}

.rhd-mode-badge--zonal {
	background: transparent;
	color: #166534;
	border-color: #86efac;
}

.rhd-mode-badge--project {
	background: transparent;
	color: #92400e;
	border-color: #fcd34d;
}

.rhd-root-chip {
	display: inline-block;
	padding: 3px 8px;
	border-radius: 0;
	font-size: 11px;
	font-weight: 600;
	background: transparent;
	color: #0369a1;
	/* border: 1px solid #7dd3fc; */
}

.rhd-mono {
	font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
	font-size: 12px;
	color: #334155;
}

.rhd-row-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	align-items: center;
}

.rhd-action-btn {
	display: inline-flex;
	align-items: center;
	padding: 5px 11px;
	border-radius: 0;
	background: transparent;
	border: 1px solid #7dd3fc;
	color: #0369a1;
	text-decoration: none;
	font-size: 12px;
	font-weight: 600;
	white-space: nowrap;
	transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.rhd-action-btn:hover {
	background: #e0f2fe;
	border-color: #0284c7;
	color: #0c4a6e;
}

.rhd-action-btn--primary {
	background: transparent;
	border-color: #0284c7;
	color: #0284c7;
}

.rhd-action-btn--primary:hover {
	background: #0284c7;
	border-color: #0284c7;
	color: #ffffff;
}

.rhd-action-pill {
	display: inline-flex;
	align-items: center;
	padding: 3px 9px;
	border-radius: 0;
	background: transparent;
	font-size: 11px;
	font-weight: 600;
	text-decoration: none;
	white-space: nowrap;
	border: 1px solid transparent;
	transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.rhd-action-pill--sky {
	background: transparent;
	color: #0369a1;
	border-color: #bae6fd;
}

.rhd-action-pill--sky:hover {
	background: #e0f2fe;
}

.rhd-action-pill--teal {
	background: transparent;
	color: #0f766e;
	border-color: #99f6e4;
}

.rhd-action-pill--teal:hover {
	background: #ccfbf1;
}

.rhd-action-pill--amber {
	background: transparent;
	color: #b45309;
	border-color: #fde68a;
}

.rhd-action-pill--amber:hover {
	background: #fef3c7;
}

.rhd-action-pill--mint {
	background: transparent;
	color: #166534;
	border-color: #bbf7d0;
}

.rhd-action-pill--mint:hover {
	background: #dcfce7;
}

.rhd-action-pill--rose {
	background: transparent;
	color: #9f1239;
	border-color: #fecdd3;
}

.rhd-action-pill--rose:hover {
	background: #ffe4e6;
}

.rhd-empty-state {
	padding: 32px;
	text-align: center;
	border: 1px dashed var(--color-border-dark, #94a3b8);
	border-radius: 8px;
	color: var(--color-text-maxcontrast);
}

.rhd-error-box {
	padding: 12px 14px;
	background: #fee2e2;
	border-left: 3px solid #dc2626;
	color: #7f1d1d;
	/* border-radius: 4px; */
	font-size: 13px;
}

.rhd-pagination {
	display: flex;
	justify-content: center;
	align-items: center;
	gap: 14px;
	padding-top: 8px;
}

.rhd-page-indicator {
	font-size: 13px;
	font-weight: 600;
	color: var(--color-main-text);
}
</style>

<style>
.toastify.dialogs {
	border-radius: 0 !important;
}
</style>
