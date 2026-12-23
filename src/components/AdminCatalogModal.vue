<template>
	<NcModal
		size="large"
		name="Manage RHD Reference Catalog (Admin)"
		@close="$emit('close')"
	>
		<div class="rhd-admin-modal">
			<div class="rhd-admin-header">
				<h2>Manage RHD Reference Catalog (Administrator Only)</h2>
				<p>
					Add new Road Zones, Circles, Divisions, Road Numbers, or Dropdown options to the master PostgreSQL catalog.
				</p>
			</div>

			<div class="rhd-tabs" role="tablist">
				<button
					v-for="tab in tabs"
					:key="tab.id"
					type="button"
					role="tab"
					class="rhd-tab-btn"
					:class="{ 'is-active': activeTab === tab.id }"
					@click="activeTab = tab.id"
				>
					{{ tab.label }}
				</button>
			</div>

			<div v-if="errorMsg" class="rhd-error-box">{{ errorMsg }}</div>

			<!-- Tab 1: Zones -->
			<div v-if="activeTab === 'zones'" class="rhd-tab-panel">
				<form class="rhd-add-row" @submit.prevent="submitZone">
					<input v-model="newZone.name" type="text" class="rhd-input-sm" placeholder="New Zone Name (e.g. Padma Zone)" required>
					<input v-model="newZone.code" type="text" class="rhd-input-sm" placeholder="Optional Code (e.g. PADMA)">
					<NcButton type="primary" native-type="submit" :disabled="busy">Add Zone</NcButton>
				</form>
				<table class="rhd-mini-table">
					<thead>
						<tr>
							<th>Zone Name</th>
							<th>Code</th>
							<th>Circles</th>
							<th>Action</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="z in catalog.zones || []" :key="z.id">
							<td>{{ z.name }}</td>
							<td><code>{{ z.code }}</code></td>
							<td>{{ (z.circles || []).length }}</td>
							<td>
								<button type="button" class="rhd-danger-link" @click="deactivate('zone', z.id, z.name)">Deactivate</button>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Tab 2: Circles -->
			<div v-if="activeTab === 'circles'" class="rhd-tab-panel">
				<form class="rhd-add-row" @submit.prevent="submitCircle">
					<select v-model="newCircle.zone_id" class="rhd-select-sm" required>
						<option value="">Select Parent Zone</option>
						<option v-for="z in catalog.zones || []" :key="z.id" :value="z.id">{{ z.name }}</option>
					</select>
					<input v-model="newCircle.name" type="text" class="rhd-input-sm" placeholder="New Circle Name" required>
					<input v-model="newCircle.code" type="text" class="rhd-input-sm" placeholder="Optional Code">
					<NcButton type="primary" native-type="submit" :disabled="busy">Add Circle</NcButton>
				</form>
				<table class="rhd-mini-table">
					<thead>
						<tr>
							<th>Zone</th>
							<th>Circle Name</th>
							<th>Code</th>
							<th>Action</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="c in flatCircles" :key="c.id">
							<td>{{ c.zoneName }}</td>
							<td>{{ c.name }}</td>
							<td><code>{{ c.code }}</code></td>
							<td>
								<button type="button" class="rhd-danger-link" @click="deactivate('circle', c.id, c.name)">Deactivate</button>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Tab 3: Divisions -->
			<div v-if="activeTab === 'divisions'" class="rhd-tab-panel">
				<form class="rhd-add-row" @submit.prevent="submitDivision">
					<select v-model="newDivision.circle_id" class="rhd-select-sm" required>
						<option value="">Select Parent Circle</option>
						<option v-for="c in flatCircles" :key="c.id" :value="c.id">{{ c.zoneName }} / {{ c.name }}</option>
					</select>
					<input v-model="newDivision.name" type="text" class="rhd-input-sm" placeholder="New Division Name" required>
					<input v-model="newDivision.code" type="text" class="rhd-input-sm" placeholder="Optional Code">
					<NcButton type="primary" native-type="submit" :disabled="busy">Add Division</NcButton>
				</form>
				<table class="rhd-mini-table">
					<thead>
						<tr>
							<th>Zone / Circle</th>
							<th>Division Name</th>
							<th>Code</th>
							<th>Action</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="d in flatDivisions" :key="d.id">
							<td>{{ d.zoneName }} / {{ d.circleName }}</td>
							<td>{{ d.name }}</td>
							<td><code>{{ d.code }}</code></td>
							<td>
								<button type="button" class="rhd-danger-link" @click="deactivate('division', d.id, d.name)">Deactivate</button>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Tab 4: Roads -->
			<div v-if="activeTab === 'roads'" class="rhd-tab-panel">
				<form class="rhd-add-row rhd-add-row--wrap" @submit.prevent="submitRoad">
					<select v-model="newRoad.road_class" class="rhd-select-sm" required>
						<option v-for="rc in roadClassOptions" :key="rc.value" :value="rc.value">{{ rc.value }}</option>
					</select>
					<input v-model="newRoad.road_number" type="text" class="rhd-input-sm" placeholder="Road No. (e.g. N-905)" required>
					<input v-model="newRoad.road_name" type="text" class="rhd-input-sm" placeholder="Road Name (optional)">
					<select v-model="newRoad.division_id" class="rhd-select-sm">
						<option value="">Any Division (Optional)</option>
						<option v-for="d in flatDivisions" :key="d.id" :value="d.id">{{ d.name }}</option>
					</select>
					<NcButton type="primary" native-type="submit" :disabled="busy">Add Road</NcButton>
				</form>
				<div class="rhd-filter-inline">
					<input v-model="roadSearch" type="text" class="rhd-input-sm" placeholder="Filter existing roads (showing first 100 matches)...">
				</div>
				<table class="rhd-mini-table">
					<thead>
						<tr>
							<th>Class</th>
							<th>Road No.</th>
							<th>Road Name</th>
							<th>Action</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="r in filteredRoadsList" :key="r.id">
							<td>{{ r.road_class }}</td>
							<td><strong>{{ r.road_number }}</strong></td>
							<td>{{ r.road_name }}</td>
							<td>
								<button type="button" class="rhd-danger-link" @click="deactivate('road', r.id, r.road_number)">Deactivate</button>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Tab 5: Dropdowns -->
			<div v-if="activeTab === 'dropdowns'" class="rhd-tab-panel">
				<form class="rhd-add-row" @submit.prevent="submitDropdown">
					<select v-model="newDropdown.category" class="rhd-select-sm" required>
						<option value="structure_type">Structure Type</option>
						<option value="road_class">Road Class</option>
					</select>
					<input v-model="newDropdown.value" type="text" class="rhd-input-sm" placeholder="Value (e.g. Viaduct)" required>
					<input v-model="newDropdown.label" type="text" class="rhd-input-sm" placeholder="Display Label (optional)">
					<NcButton type="primary" native-type="submit" :disabled="busy">Add Option</NcButton>
				</form>
				<table class="rhd-mini-table">
					<thead>
						<tr>
							<th>Category</th>
							<th>Value</th>
							<th>Label</th>
							<th>Action</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="opt in flatDropdowns" :key="opt.id">
							<td><code>{{ opt.category }}</code></td>
							<td><strong>{{ opt.value }}</strong></td>
							<td>{{ opt.label }}</td>
							<td>
								<button type="button" class="rhd-danger-link" @click="deactivate('dropdown', opt.id, opt.value)">Deactivate</button>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="rhd-admin-footer">
				<NcButton type="secondary" @click="$emit('close')">Done</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script setup>
import { computed, ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { showSuccess } from '@nextcloud/dialogs'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcButton from '@nextcloud/vue/components/NcButton'

const props = defineProps({
	catalog: {
		type: Object,
		required: true,
	},
})

const emit = defineEmits(['close', 'updated'])

const tabs = [
	{ id: 'zones', label: 'Zones' },
	{ id: 'circles', label: 'Circles' },
	{ id: 'divisions', label: 'Divisions' },
	{ id: 'roads', label: 'Road Numbers' },
	{ id: 'dropdowns', label: 'Dropdowns' },
]

const activeTab = ref('zones')
const busy = ref(false)
const errorMsg = ref('')
const roadSearch = ref('')

const newZone = ref({ name: '', code: '' })
const newCircle = ref({ zone_id: '', name: '', code: '' })
const newDivision = ref({ circle_id: '', name: '', code: '' })
const newRoad = ref({ road_class: 'N', road_number: '', road_name: '', division_id: '' })
const newDropdown = ref({ category: 'structure_type', value: '', label: '' })

const flatCircles = computed(() => {
	const out = []
	for (const z of props.catalog?.zones || []) {
		for (const c of z.circles || []) {
			out.push({ ...c, zoneName: z.name })
		}
	}
	return out
})

const flatDivisions = computed(() => {
	const out = []
	for (const z of props.catalog?.zones || []) {
		for (const c of z.circles || []) {
			for (const d of c.divisions || []) {
				out.push({ ...d, zoneName: z.name, circleName: c.name })
			}
		}
	}
	return out
})

const roadClassOptions = computed(() => {
	const list = props.catalog?.dropdowns?.road_class || []
	return list.length ? list : [{ value: 'N' }, { value: 'R' }, { value: 'Z' }]
})

const filteredRoadsList = computed(() => {
	const q = roadSearch.value.trim().toLowerCase()
	const list = props.catalog?.roads || []
	const matched = q
		? list.filter((r) => r.road_number.toLowerCase().includes(q) || (r.road_name || '').toLowerCase().includes(q))
		: list
	return matched.slice(0, 100)
})

const flatDropdowns = computed(() => {
	const dd = props.catalog?.dropdowns || {}
	return [...(dd.structure_type || []), ...(dd.road_class || [])]
})

const runMutation = async (fn, successMsg) => {
	errorMsg.value = ''
	busy.value = true
	try {
		await fn()
		showSuccess(successMsg)
		emit('updated')
	} catch (err) {
		errorMsg.value = err?.response?.data?.message || err?.message || 'Operation failed.'
	} finally {
		busy.value = false
	}
}

const submitZone = () => runMutation(async () => {
	await axios.post(generateUrl('/apps/rhd_bridge_archive_entry_app/api/admin/catalog/zone'), newZone.value)
	newZone.value = { name: '', code: '' }
}, 'Zone added to RHD catalog.')

const submitCircle = () => runMutation(async () => {
	await axios.post(generateUrl('/apps/rhd_bridge_archive_entry_app/api/admin/catalog/circle'), {
		...newCircle.value,
		zone_id: Number(newCircle.value.zone_id),
	})
	newCircle.value = { zone_id: newCircle.value.zone_id, name: '', code: '' }
}, 'Circle added to RHD catalog.')

const submitDivision = () => runMutation(async () => {
	await axios.post(generateUrl('/apps/rhd_bridge_archive_entry_app/api/admin/catalog/division'), {
		...newDivision.value,
		circle_id: Number(newDivision.value.circle_id),
	})
	newDivision.value = { circle_id: newDivision.value.circle_id, name: '', code: '' }
}, 'Division added to RHD catalog.')

const submitRoad = () => runMutation(async () => {
	await axios.post(generateUrl('/apps/rhd_bridge_archive_entry_app/api/admin/catalog/road'), {
		road_class: newRoad.value.road_class,
		road_number: newRoad.value.road_number,
		road_name: newRoad.value.road_name,
		division_id: newRoad.value.division_id ? Number(newRoad.value.division_id) : null,
	})
	newRoad.value = { road_class: newRoad.value.road_class, road_number: '', road_name: '', division_id: '' }
}, 'Road Number added to RHD catalog.')

const submitDropdown = () => runMutation(async () => {
	await axios.post(generateUrl('/apps/rhd_bridge_archive_entry_app/api/admin/catalog/dropdown'), newDropdown.value)
	newDropdown.value = { category: newDropdown.value.category, value: '', label: '' }
}, 'Dropdown option added to RHD catalog.')

const deactivate = (type, id, label) => {
	if (!window.confirm(`Deactivate "${label}" from the active dropdown catalog? Existing archive entries are not affected.`)) {
		return
	}
	runMutation(async () => {
		await axios.delete(generateUrl(`/apps/rhd_bridge_archive_entry_app/api/admin/catalog/${type}/${id}`))
	}, `Removed "${label}" from active catalog.`)
}
</script>

<style scoped>
.rhd-admin-modal {
	padding: 24px 28px;
	display: flex;
	flex-direction: column;
	gap: 18px;
	max-height: 82vh;
	overflow-y: auto;
	background: #f8fafc;
	color: #0f172a;
	color-scheme: light;
}

.rhd-admin-header h2 {
	margin: 0 0 4px;
	font-size: 19px;
	font-weight: 700;
}

.rhd-admin-header p {
	margin: 0;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.rhd-tabs {
	display: flex;
	gap: 6px;
	border-bottom: 1px solid var(--color-border, #cbd5e1);
	padding-bottom: 8px;
	flex-wrap: wrap;
}

.rhd-tab-btn {
	padding: 6px 14px;
	border: 1px solid var(--color-border-dark, #94a3b8);
	border-radius: 6px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	cursor: pointer;
	font-size: 13px;
	font-weight: 500;
}

.rhd-tab-btn.is-active {
	background: var(--color-primary-element, #00679e);
	border-color: var(--color-primary-element, #00679e);
	color: var(--color-primary-element-text, #ffffff);
	font-weight: 600;
}

.rhd-tab-panel {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.rhd-add-row {
	display: flex;
	gap: 8px;
	align-items: center;
	flex-wrap: wrap;
}

.rhd-input-sm,
.rhd-select-sm {
	height: 36px;
	padding: 4px 10px;
	border: 1px solid var(--color-border-dark, #94a3b8);
	border-radius: 6px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 13px;
	min-width: 150px;
	flex: 1;
}

.rhd-mini-table {
	width: 100%;
	border-collapse: collapse;
	font-size: 13px;
}

.rhd-mini-table th,
.rhd-mini-table td {
	text-align: left;
	padding: 7px 10px;
	border-bottom: 1px solid var(--color-border, #e2e8f0);
}

.rhd-mini-table th {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	background: var(--color-background-hover, #f8fafc);
}

.rhd-danger-link {
	background: transparent;
	border: none;
	color: var(--color-error, #c92a2a);
	cursor: pointer;
	font-size: 12px;
	font-weight: 600;
}

.rhd-error-box {
	padding: 10px 12px;
	background: #fee2e2;
	border-left: 3px solid #dc2626;
	color: #7f1d1d;
	border-radius: 4px;
	font-size: 13px;
}

.rhd-admin-footer {
	display: flex;
	justify-content: flex-end;
	padding-top: 8px;
	border-top: 1px solid var(--color-border, #e2e8f0);
}
</style>
