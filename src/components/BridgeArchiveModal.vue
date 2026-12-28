<template>
	<NcModal
		size="large"
		name="New Bridge Archive Entry"
		:can-close="!submitting"
		@close="handleClose"
	>
		<div class="rhd-modal-body">
			<div class="rhd-modal-header">
				<h2>New Bridge Design Archive Entry</h2>
				<p class="rhd-modal-subtitle">
					Provision a standardized RHD Bridge Design folder tree with standard document folders, metadata.json, and search indexing.
				</p>
			</div>

			<div v-if="loadingInit" class="rhd-status-box">
				Loading RHD archive mounts and reference catalog...
			</div>

			<div v-else-if="initError" class="rhd-error-box">
				{{ initError }}
			</div>

			<!-- Success Screen -->
			<div v-else-if="step === 'done' && commitResult" class="rhd-success-panel">
				<h3>Archive Entry Provisioned Successfully</h3>
				<p class="rhd-path-code">{{ commitResult.full_path }}</p>
				<div v-if="commitResult.uploaded_files?.length" class="rhd-uploaded-summary">
					<span class="rhd-label-sm">Uploaded {{ commitResult.uploaded_files.length }} file(s):</span>
					<ul class="rhd-file-list">
						<li
							v-for="(f, idx) in commitResult.uploaded_files"
							:key="`${f.folder}-${f.saved_name}-${idx}`"
							class="rhd-file-item"
						>
							<span class="rhd-file-item-meta">
								<span v-if="f.folder" class="rhd-folder-tag">{{ f.folder }}</span>
								<span>{{ f.saved_name }}</span>
							</span>
							<span class="rhd-file-size">{{ formatBytes(f.size) }}</span>
						</li>
					</ul>
				</div>

				<div class="rhd-modal-actions">
					<NcButton type="primary" @click="openInCurrentTab(commitResult.folder_url)">
						Open Folder
					</NcButton>
					<a
						:href="commitResult.folder_url"
						target="_blank"
						rel="noopener noreferrer"
						class="rhd-link-btn"
					>
						Open in New Tab
					</a>
					<NcButton type="secondary" @click="handleClose">
						Close
					</NcButton>
				</div>
			</div>

			<!-- Conflict Resolution Step -->
			<div v-else-if="step === 'conflict' && checkResult" class="rhd-conflict-panel">
				<h3>Existing Bridge Entry Detected</h3>
				<p>
					An archive folder already exists at:
				</p>
				<p class="rhd-path-code">{{ checkResult.full_path }}</p>
				<p v-if="checkResult.existing_phases?.length" class="rhd-hint">
					Existing phases found:
					<strong>{{ checkResult.existing_phases.map((p) => `Phase ${p}`).join(', ') }}</strong>
				</p>
				<p v-else class="rhd-hint">
					No phase subfolders exist yet inside this structure folder.
				</p>

				<div class="rhd-conflict-options">
					<label
						class="rhd-conflict-option"
						:class="{ 'is-selected': conflictChoice === 'new_phase', 'is-disabled': !checkResult.available_phases?.length }"
					>
						<input
							v-model="conflictChoice"
							type="radio"
							value="new_phase"
							:disabled="!checkResult.available_phases?.length"
						>
						<div class="rhd-conflict-option-content">
							<strong>Option 1 — Create New Phase Folder</strong>
							<span>Creates a dedicated Phase subfolder with its own Scanned Drawings, CAD, Borelogs and Geotechnical, Analysis Files, Official Correspondence, and metadata.json.</span>
							<div v-if="conflictChoice === 'new_phase'" class="rhd-inline-select">
								<label for="rhd-new-phase-select">Select Phase:</label>
								<select id="rhd-new-phase-select" v-model="selectedNewPhase" class="rhd-select-sm">
									<option
										v-for="p in [1, 2, 3, 4, 5]"
										:key="p"
										:value="p"
										:disabled="checkResult.existing_phases.includes(p)"
									>
										Phase {{ p }} {{ checkResult.existing_phases.includes(p) ? '(Already exists)' : '' }}
									</option>
								</select>
							</div>
						</div>
					</label>

					<label
						class="rhd-conflict-option"
						:class="{ 'is-selected': conflictChoice === 'append' }"
					>
						<input
							v-model="conflictChoice"
							type="radio"
							value="append"
						>
						<div class="rhd-conflict-option-content">
							<strong>Option 2 — Append to Existing Folder</strong>
							<span>Ensures all standard document folders exist, uploads any attached files into their selected folders, and updates metadata.json + search index.</span>
							<div v-if="conflictChoice === 'append'" class="rhd-inline-select">
								<label for="rhd-append-target-select">Target Folder:</label>
								<select id="rhd-append-target-select" v-model="selectedAppendPhase" class="rhd-select-sm">
									<option value="">Base Folder ({{ form.structure_type }})</option>
									<option
										v-for="p in checkResult.existing_phases"
										:key="p"
										:value="String(p)"
									>
										Existing Phase {{ p }}
									</option>
								</select>
							</div>
						</div>
					</label>
				</div>

				<div v-if="formError" class="rhd-error-box">{{ formError }}</div>

				<div class="rhd-modal-actions">
					<NcButton type="secondary" :disabled="submitting" @click="step = 'form'">
						Back to Form
					</NcButton>
					<NcButton type="primary" :disabled="submitting" @click="submitConflictResolution">
						{{ submitting ? 'Provisioning...' : 'Confirm & Proceed' }}
					</NcButton>
				</div>
			</div>

			<!-- Main Creation Form -->
			<form v-else class="rhd-form-container" @submit.prevent="handleCheckAndCreate">
				<!-- Archive Root Selector (multi-root executives or read-only badge for division engineers) -->
				<div class="rhd-root-bar">
					<div class="rhd-root-bar-left">
						<span class="rhd-label">Target Archive Root</span>
						<select
							v-if="allowedRoots.length > 1"
							v-model="selectedArchiveRoot"
							class="rhd-select-sm"
						>
							<option
								v-for="opt in allowedRoots"
								:key="opt.canonical"
								:value="opt.canonical"
							>
								{{ opt.label }} ({{ opt.mountPath }})
							</option>
						</select>
						<span v-else-if="allowedRoots.length === 1" class="rhd-root-badge">
							{{ allowedRoots[0].label }} ({{ allowedRoots[0].mountPath }})
						</span>
					</div>
				</div>

				<ArchiveCriteriaFields
					v-model="form"
					:catalog="catalog"
					mode="create"
				/>

				<!-- Destination Path Preview -->
				<div class="rhd-preview-bar">
					<span class="rhd-preview-label">Destination Path Preview:</span>
					<code class="rhd-preview-path">{{ destinationPreview }}</code>
				</div>

				<!-- Multi-Category Document Upload Section -->
				<div class="rhd-upload-section">
					<div class="rhd-upload-header">
						<span class="rhd-label">Upload Documents by Folder (Optional — streamed directly to archive storage)</span>
						<span v-if="totalSelectedFiles > 0" class="rhd-total-pill">
							{{ totalSelectedFiles }} file(s) queued
						</span>
					</div>

					<div class="rhd-category-rows">
						<div
							v-for="cat in documentCategories"
							:key="cat.key"
							class="rhd-category-row"
						>
							<div class="rhd-category-row-top">
								<div class="rhd-category-title-wrap">
									<span class="rhd-category-badge" :class="`rhd-category-badge--${cat.tone}`">
										{{ cat.label }}
									</span>
									<span v-if="filesByCategory[cat.key].length > 0" class="rhd-count-pill">
										{{ filesByCategory[cat.key].length }} file(s)
									</span>
								</div>

								<label class="rhd-subfolder-inline">
									<span class="rhd-sr-only">Optional subfolders for {{ cat.label }}</span>
									<input
										v-model="subfoldersByCategory[cat.key]"
										type="text"
										class="rhd-input-xs"
										maxlength="300"
										:placeholder="`Optional subfolders (comma-separated)`"
									>
								</label>
							</div>

							<div class="rhd-file-picker">
								<input
									type="file"
									multiple
									@change="onCategoryFilesSelected(cat.key, $event)"
								>
							</div>

							<ul v-if="filesByCategory[cat.key].length > 0" class="rhd-file-list">
								<li
									v-for="(file, idx) in filesByCategory[cat.key]"
									:key="`${cat.key}-${file.name}-${idx}`"
									class="rhd-file-item"
								>
									<span class="rhd-file-item-meta">
										<!-- <span class="rhd-folder-tag">{{ cat.label }}<template v-if="subfoldersByCategory[cat.key].trim()"> / {{ subfoldersByCategory[cat.key].trim() }}</template></span> -->
										<span>{{ file.name }} ({{ formatBytes(file.size) }})</span>
									</span>
									<button type="button" class="rhd-remove-file" @click="removeCategoryFile(cat.key, idx)">
										Remove
									</button>
								</li>
							</ul>
						</div>
					</div>
				</div>

				<div v-if="formError" class="rhd-error-box">{{ formError }}</div>

				<div class="rhd-modal-actions">
					<NcButton type="secondary" native-type="button" :disabled="submitting" @click="handleClose">
						Cancel
					</NcButton>
					<NcButton type="primary" native-type="submit" :disabled="submitting || allowedRoots.length === 0">
						{{ submitting ? 'Checking & Creating...' : 'Create Archive Entry' }}
					</NcButton>
				</div>
			</form>
		</div>
	</NcModal>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcButton from '@nextcloud/vue/components/NcButton'
import ArchiveCriteriaFields from './ArchiveCriteriaFields.vue'

const props = defineProps({
	currentPath: {
		type: String,
		default: '/',
	},
})

const emit = defineEmits(['close', 'created'])

const loadingInit = ref(true)
const initError = ref('')
const formError = ref('')
const submitting = ref(false)
const step = ref('form') // 'form' | 'conflict' | 'done'

const catalog = ref({ zones: [], roads: [], dropdowns: {} })
const allowedRoots = ref([])
const selectedArchiveRoot = ref('')

const form = ref({
	work_mode: 'zonal',
	project_name: '',
	package_no: '',
	road_zone: '',
	road_circle: '',
	road_division: '',
	road_class: 'N',
	road_number: '',
	chainage_km: '',
	chainage_m: '',
	structure_type: 'Bridge',
	phase_number: '',
	gps_easting: '',
	gps_northing: '',
	entry_year: String(new Date().getFullYear()),
	drawing_no: '',
	note_no: '',
	struct_name: '',
})

const documentCategories = [
	{ key: 'scanned_drawings', label: 'Scanned Drawings', tone: 'sky' },
	{ key: 'cad', label: 'CAD', tone: 'teal' },
	{ key: 'borelogs_geotech', label: 'Borelogs and Geotechnical', tone: 'amber' },
	{ key: 'analysis_files', label: 'Analysis Files', tone: 'mint' },
	{ key: 'correspondence', label: 'Official Correspondence', tone: 'rose' },
]

const filesByCategory = ref({
	scanned_drawings: [],
	cad: [],
	borelogs_geotech: [],
	analysis_files: [],
	correspondence: [],
})

const subfoldersByCategory = ref({
	scanned_drawings: '',
	cad: '',
	borelogs_geotech: '',
	analysis_files: '',
	correspondence: '',
})

const totalSelectedFiles = computed(() => {
	return Object.values(filesByCategory.value).reduce((sum, list) => sum + list.length, 0)
})

const checkResult = ref(null)
const conflictChoice = ref('new_phase')
const selectedNewPhase = ref(1)
const selectedAppendPhase = ref('')
const commitResult = ref(null)

const activeRootObj = computed(() => {
	return allowedRoots.value.find((r) => r.canonical === selectedArchiveRoot.value) || allowedRoots.value[0] || null
})

const destinationPreview = computed(() => {
	const rootPath = activeRootObj.value?.mountPath || '/{Archive Root}'
	const parts = [rootPath]
	if (form.value.work_mode === 'project') {
		parts.push(form.value.project_name.trim() || '{Project Name}')
		parts.push(form.value.package_no.trim() || '{Package No.}')
	}
	parts.push(form.value.road_zone.trim() || '{Road Zone}')
	parts.push(form.value.road_circle.trim() || '{Road Circle}')
	parts.push(form.value.road_division.trim() || '{Road Division}')

	const rc = (form.value.road_class || 'N').trim().toUpperCase()
	let rn = (form.value.road_number || '').trim()
	if (rn.toUpperCase().startsWith(rc + '-')) {
		rn = rn.slice(rc.length + 1)
	}
	parts.push(rn ? `${rc}-${rn}` : `${rc}-{Road Number}`)

	const km = form.value.chainage_km !== '' ? parseInt(form.value.chainage_km, 10) : null
	const m = form.value.chainage_m !== '' ? parseInt(form.value.chainage_m, 10) : null
	const ch = (km !== null && !Number.isNaN(km) && m !== null && !Number.isNaN(m))
		? `${km}+${String(m).padStart(3, '0')}`
		: '{km}+{mmm}'
	parts.push(ch)
	parts.push(form.value.structure_type || '{Type}')

	return parts.join('/')
})

onMounted(async () => {
	try {
		const [ctxRes, catRes] = await Promise.all([
			axios.get(generateUrl('/apps/rhd_bridge_archive_entry_app/api/context'), {
				params: { current_path: props.currentPath },
			}),
			axios.get(generateUrl('/apps/rhd_bridge_archive_entry_app/api/catalog')),
		])

		catalog.value = catRes.data || { zones: [], roads: [], dropdowns: {} }
		allowedRoots.value = ctxRes.data?.allowed_roots || []
		selectedArchiveRoot.value = ctxRes.data?.resolved_root?.canonical || allowedRoots.value[0]?.canonical || ''

		if (allowedRoots.value.length === 0) {
			initError.value = 'No RHD Bridge Design Archive mount is assigned to your account. Please contact your Nextcloud administrator.'
		}
	} catch (err) {
		initError.value = err?.response?.data?.message || err?.message || 'Failed to initialize archive modal.'
	} finally {
		loadingInit.value = false
	}
})

const onCategoryFilesSelected = (categoryKey, event) => {
	const files = Array.from(event.target.files || [])
	if (files.length > 0) {
		filesByCategory.value[categoryKey] = [...filesByCategory.value[categoryKey], ...files]
	}
	event.target.value = ''
}

const removeCategoryFile = (categoryKey, idx) => {
	filesByCategory.value[categoryKey].splice(idx, 1)
}

const formatBytes = (bytes) => {
	if (!bytes) return '0 B'
	const units = ['B', 'KB', 'MB', 'GB']
	const i = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1)
	return `${(bytes / (1024 ** i)).toFixed(i === 0 ? 0 : 1)} ${units[i]}`
}

const buildPayloadFields = () => ({
	...form.value,
	current_path: props.currentPath,
	archive_root: selectedArchiveRoot.value,
})

const handleCheckAndCreate = async () => {
	formError.value = ''
	submitting.value = true
	try {
		const checkRes = await axios.post(
			generateUrl('/apps/rhd_bridge_archive_entry_app/api/check'),
			buildPayloadFields(),
		)
		checkResult.value = checkRes.data

		if (!checkResult.value?.exists) {
			await executeCommit('create', null)
		} else {
			const avail = checkResult.value.available_phases || []
			if (avail.length > 0) {
				conflictChoice.value = 'new_phase'
				selectedNewPhase.value = avail[0]
			} else {
				conflictChoice.value = 'append'
			}
			selectedAppendPhase.value = ''
			step.value = 'conflict'
		}
	} catch (err) {
		formError.value = err?.response?.data?.message || err?.message || 'Validation or existence check failed.'
	} finally {
		submitting.value = false
	}
}

const submitConflictResolution = async () => {
	formError.value = ''
	submitting.value = true
	try {
		if (conflictChoice.value === 'new_phase') {
			await executeCommit('new_phase', Number(selectedNewPhase.value))
		} else {
			const appendPhase = selectedAppendPhase.value !== '' ? Number(selectedAppendPhase.value) : null
			await executeCommit('append', appendPhase)
		}
	} catch (err) {
		formError.value = err?.response?.data?.message || err?.message || 'Failed to commit archive entry.'
	} finally {
		submitting.value = false
	}
}

const executeCommit = async (resolution, phaseNumber) => {
	const fd = new FormData()
	const payload = buildPayloadFields()
	for (const [k, v] of Object.entries(payload)) {
		if (v !== null && v !== undefined && v !== '') {
			fd.append(k, String(v))
		}
	}
	fd.set('resolution', resolution)
	if (phaseNumber !== null && phaseNumber !== undefined) {
		fd.set('phase_number', String(phaseNumber))
	} else {
		fd.delete('phase_number')
	}
	for (const cat of documentCategories) {
		const sub = (subfoldersByCategory.value[cat.key] || '').trim()
		if (sub) {
			fd.set(`subfolder_${cat.key}`, sub)
		}
		for (const file of filesByCategory.value[cat.key] || []) {
			fd.append(`files_${cat.key}[]`, file, file.name)
		}
	}

	const res = await axios.post(
		generateUrl('/apps/rhd_bridge_archive_entry_app/api/commit'),
		fd,
		{
			headers: { 'Content-Type': 'multipart/form-data' },
		},
	)

	commitResult.value = res.data
	step.value = 'done'
	showSuccess('RHD Bridge Archive entry provisioned successfully.')
	emit('created', res.data)
}

const openInCurrentTab = (url) => {
	if (!url) return
	window.location.assign(url)
}

const handleClose = () => {
	if (submitting.value) return
	emit('close')
}
</script>

<style scoped>
.rhd-modal-body {
	padding: 26px 30px;
	display: flex;
	flex-direction: column;
	gap: 20px;
	max-height: 84vh;
	overflow-y: auto;
	background: #f8fafc;
	color: #0f172a;
	color-scheme: light;
}

.rhd-modal-header h2 {
	margin: 0 0 6px;
	font-size: 20px;
	font-weight: 700;
	color: #0f172a;
}

.rhd-modal-subtitle {
	margin: 0;
	font-size: 13px;
	color: #475569;
}

.rhd-form-container {
	display: flex;
	flex-direction: column;
	gap: 22px;
}

.rhd-root-bar {
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 12px 14px;
	/* background: #ecfeff; */
	border: 1px solid #353030;
	/* border-radius: 6px; */
}

.rhd-root-bar-left {
	display: flex;
	align-items: center;
	gap: 12px;
	flex-wrap: wrap;
}

.rhd-root-badge {
	font-size: 13px;
	font-weight: 600;
	color: #155e75;
}

.rhd-preview-bar {
	padding: 12px 14px;
	background: #f1f5f9;
	border-left: 5px solid #00679e;
	border-radius: 0;
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.rhd-preview-label {
	font-size: 12px;
	font-weight: 600;
	color: #475569;
}

.rhd-preview-path,
.rhd-path-code {
	font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
	font-size: 13px;
	word-break: break-all;
	color: #0f172a;
}

.rhd-upload-section {
	border-top: 1px solid #cbd5e1;
	padding-top: 18px;
	display: flex;
	flex-direction: column;
	gap: 14px;
}

.rhd-upload-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	flex-wrap: wrap;
}

.rhd-total-pill {
	padding: 3px 10px;
	border-radius: 5px;
	font-size: 12px;
	font-weight: 600;
	background: #dcfce7;
	color: #166534;
	border: 1px solid #86efac;
}

.rhd-category-rows {
	display: flex;
	flex-direction: column;
}

.rhd-category-row {
	display: flex;
	flex-direction: column;
	gap: 10px;
	padding: 14px 0;
	border-bottom: 1px solid #e2e8f0;
}

.rhd-category-row:last-child {
	border-bottom: none;
	padding-bottom: 4px;
}

.rhd-category-row-top {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	flex-wrap: wrap;
}

.rhd-category-title-wrap {
	display: flex;
	align-items: center;
	gap: 8px;
}

.rhd-category-badge {
	display: inline-block;
	/* padding: 0px 11px; */
	/* border-radius: 5px; */
	font-size: 17px;
	font-weight: 600;
	/* border: 1px solid transparent; */
}

.rhd-category-badge--sky {
	/* background: #e0f2fe; */
	color: #0369a1;
	/* border-color: #7dd3fc; */
}

.rhd-category-badge--teal {
	/* background: #ccfbf1; */
	color: #115e59;
	/* border-color: #5eead4; */
}

.rhd-category-badge--amber {
	/* background: #fef3c7; */
	color: #92400e;
	/* border-color: #fcd34d; */
}

.rhd-category-badge--mint {
	/* background: #dcfce7; */
	color: #166534;
	/* border-color: #86efac; */
}

.rhd-category-badge--rose {
	/* background: #ffe4e6; */
	color: #9f1239;
	/* border-color: #fda4af; */
}

.rhd-count-pill {
	padding: 2px 8px;
	border-radius: 4px;
	font-size: 11px;
	font-weight: 600;
	background: #f1f5f9;
	color: #334155;
	border: 1px solid #cbd5e1;
}

.rhd-subfolder-inline {
	flex: 1;
	min-width: 220px;
	max-width: 320px;
	margin: 0;
}

.rhd-input-xs {
	width: 100%;
	height: 34px;
	padding: 4px 10px;
	border: 1px solid #cbd5e1;
	border-radius: 0;
	background: #ffffff;
	color: #0f172a;
	font-size: 12px;
	box-sizing: border-box;
	color-scheme: light;
}

.rhd-input-xs:focus {
	outline: none;
	border-color: #0284c7;
	box-shadow: 0 0 0 2px rgba(2, 132, 199, 0.15);
}

.rhd-sr-only {
	position: absolute;
	width: 1px;
	height: 1px;
	padding: 0;
	margin: -1px;
	overflow: hidden;
	clip: rect(0, 0, 0, 0);
	white-space: nowrap;
	border: 0;
}

.rhd-file-item-meta {
	display: flex;
	align-items: center;
	gap: 8px;
	flex-wrap: wrap;
}

.rhd-folder-tag {
	display: inline-block;
	padding: 2px 7px;
	border-radius: 4px;
	font-size: 11px;
	font-weight: 600;
	background: #e0f2fe;
	color: #0369a1;
	border: 1px solid #bae6fd;
}

.rhd-file-size {
	font-size: 12px;
	color: #475569;
}

.rhd-uploaded-summary {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.rhd-field-label {
	display: flex;
	flex-direction: column;
	gap: 7px;
	margin: 0;
}

.rhd-label {
	font-size: 13px;
	font-weight: 600;
	color: #1e293b;
}

.rhd-label-sm {
	font-size: 13px;
	font-weight: 600;
	color: #334155;
}

.rhd-input-sm,
.rhd-select-sm {
	height: 40px;
	padding: 6px 12px;
	border: 1px solid #bae6fd;
	border-radius: 0;
	background: #ffffff;
	color: #0f172a;
	font-size: 14px;
	box-sizing: border-box;
	color-scheme: light;
}

.rhd-input-sm:focus,
.rhd-select-sm:focus {
	outline: none;
	border-color: #0284c7;
	box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.16);
}

.rhd-file-picker input[type='file'] {
	width: 100%;
	padding: 3px 11px;
	background: #f0f9ff;
	color: #0f172a;
	border: 1px solid #bae6fd;
	border-radius: 0;
	font-size: 13px;
	color-scheme: light;
	box-sizing: border-box;
}

.rhd-file-picker input[type='file']::file-selector-button {
	margin-right: 12px;
	padding: 6px 14px;
	border: 1px solid #7dd3fc;
	border-radius: 0;
	background: #e0f2fe;
	color: #0369a1;
	font-weight: 600;
	font-size: 13px;
	cursor: pointer;
}

.rhd-file-picker input[type='file']::file-selector-button:hover {
	background: #bae6fd;
}

.rhd-file-list {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.rhd-file-item {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 8px 12px;
	/* background: #f0fdf4; */
	color: #14532d;
	border: 1px solid #bbf7d0;
	/* border-radius: 5px; */
	font-size: 13px;
}

.rhd-remove-file {
	padding: 3px 9px;
	/* background: #ffe4e6; */
	border: 1px solid #fecdd3;
	border-radius: 4px;
	color: #be123c;
	cursor: pointer;
	font-weight: 600;
	font-size: 12px;
}

.rhd-remove-file:hover {
	background: #fecdd3;
}

.rhd-conflict-panel,
.rhd-success-panel {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.rhd-conflict-options {
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.rhd-conflict-option {
	display: flex;
	align-items: flex-start;
	gap: 10px;
	padding: 12px;
	border: 1px solid var(--color-border-dark, #94a3b8);
	border-radius: 6px;
	cursor: pointer;
}

.rhd-conflict-option.is-selected {
	border-color: var(--color-primary-element, #00679e);
	background: var(--color-primary-element-light, #e6f2f8);
}

.rhd-conflict-option.is-disabled {
	opacity: 0.55;
	cursor: not-allowed;
}

.rhd-conflict-option-content {
	display: flex;
	flex-direction: column;
	gap: 4px;
	font-size: 13px;
}

.rhd-inline-select {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-top: 6px;
}

.rhd-error-box {
	padding: 10px 12px;
	background: #fee2e2;
	border-left: 3px solid #dc2626;
	color: #7f1d1d;
	/* border-radius: 4px; */
	font-size: 13px;
}

.rhd-status-box {
	padding: 16px;
	text-align: center;
	color: var(--color-text-maxcontrast);
}

.rhd-modal-actions {
	display: flex;
	justify-content: flex-end;
	align-items: center;
	gap: 10px;
	padding-top: 8px;
	border-top: 1px solid var(--color-border, #e2e8f0);
}

.rhd-link-btn {
	display: inline-flex;
	align-items: center;
	height: 36px;
	padding: 0 14px;
	background: #e0f2fe;
	border: 1px solid #7dd3fc;
	border-radius: 18px;
	color: #0369a1;
	text-decoration: none;
	font-size: 13px;
	font-weight: 600;
}

.rhd-link-btn:hover {
	background: #bae6fd;
}
</style>

<style>
.toastify.dialogs {
	border-radius: 0 !important;
}
</style>
