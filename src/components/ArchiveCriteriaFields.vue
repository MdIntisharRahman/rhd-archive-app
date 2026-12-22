<template>
	<div class="rhd-criteria-form">
		<!-- Search-only top bar: Free-text keyword + Archive Root filter -->
		<div v-if="mode === 'search'" class="rhd-grid rhd-grid--2">
			<div class="rhd-field">
				<label class="rhd-label" for="rhd-keyword">Quick Keyword Search</label>
				<input
					id="rhd-keyword"
					type="text"
					class="rhd-input"
					:value="modelValue.q"
					placeholder="Search project, package, zone, road, drawing no., note no., path..."
					@input="updateField('q', $event.target.value)"
				>
			</div>

			<div v-if="rootOptions.length > 1" class="rhd-field">
				<label class="rhd-label" for="rhd-root-filter">Archive Root</label>
				<select
					id="rhd-root-filter"
					class="rhd-select"
					:value="modelValue.archive_root"
					@change="updateField('archive_root', $event.target.value)"
				>
					<option value="">All Accessible Roots</option>
					<option
						v-for="opt in rootOptions"
						:key="opt.canonical"
						:value="opt.canonical"
					>
						{{ opt.label }}
					</option>
				</select>
			</div>
		</div>

		<!-- Work Mode selector -->
		<div class="rhd-field">
			<span class="rhd-label">
				Work Mode <span v-if="mode === 'create'" class="rhd-req">*</span>
			</span>
			<div class="rhd-radio-group" role="radiogroup" aria-label="Work Mode">
				<label
					v-if="mode === 'search'"
					class="rhd-radio-pill"
					:class="{ 'is-active': modelValue.work_mode === '' }"
				>
					<input
						type="radio"
						name="rhd_work_mode"
						value=""
						:checked="modelValue.work_mode === ''"
						@change="updateField('work_mode', '')"
					>
					<span>All Modes</span>
				</label>
				<label
					class="rhd-radio-pill"
					:class="{ 'is-active': modelValue.work_mode === 'zonal' }"
				>
					<input
						type="radio"
						name="rhd_work_mode"
						value="zonal"
						:checked="modelValue.work_mode === 'zonal'"
						@change="updateField('work_mode', 'zonal')"
					>
					<span>Zonal Demand</span>
				</label>
				<label
					class="rhd-radio-pill"
					:class="{ 'is-active': modelValue.work_mode === 'project' }"
				>
					<input
						type="radio"
						name="rhd_work_mode"
						value="project"
						:checked="modelValue.work_mode === 'project'"
						@change="updateField('work_mode', 'project')"
					>
					<span>Project Work</span>
				</label>
			</div>
		</div>

		<!-- Project Name & Package No. (shown for Project Work or Search mode) -->
		<div
			v-if="modelValue.work_mode === 'project' || (mode === 'search' && modelValue.work_mode === '')"
			class="rhd-grid rhd-grid--2"
		>
			<div class="rhd-field">
				<label class="rhd-label" for="rhd-project-name">
					Project Name <span v-if="mode === 'create' && modelValue.work_mode === 'project'" class="rhd-req">*</span>
				</label>
				<input
					id="rhd-project-name"
					type="text"
					class="rhd-input"
					maxlength="120"
					:required="mode === 'create' && modelValue.work_mode === 'project'"
					:value="modelValue.project_name"
					placeholder="e.g. Western Bangladesh Bridge Improvement Project"
					@input="updateField('project_name', $event.target.value)"
				>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-package-no">
					Package No. <span v-if="mode === 'create' && modelValue.work_mode === 'project'" class="rhd-req">*</span>
				</label>
				<input
					id="rhd-package-no"
					type="text"
					class="rhd-input"
					maxlength="80"
					:required="mode === 'create' && modelValue.work_mode === 'project'"
					:value="modelValue.package_no"
					placeholder="e.g. PW-04"
					@input="updateField('package_no', $event.target.value)"
				>
			</div>
		</div>

		<!-- Road Hierarchy: Zone, Circle, Division (from RHD Catalog DB with custom-value reminder) -->
		<div class="rhd-grid rhd-grid--3">
			<div class="rhd-field">
				<label class="rhd-label" for="rhd-zone">
					Road Zone <span v-if="mode === 'create'" class="rhd-req">*</span>
				</label>
				<input
					id="rhd-zone"
					type="text"
					class="rhd-input"
					list="rhd-zone-options"
					maxlength="120"
					:required="mode === 'create'"
					:value="modelValue.road_zone"
					placeholder="Select or type Road Zone"
					@input="onZoneInput($event.target.value)"
				>
				<datalist id="rhd-zone-options">
					<option v-for="z in zonesList" :key="z.id" :value="z.name" />
				</datalist>
				<p v-if="mode === 'create' && isCustomZone" class="rhd-custom-notice">
					Custom Zone not in official RHD catalog. Verify spelling or ask an Administrator to add it.
				</p>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-circle">
					Road Circle <span v-if="mode === 'create'" class="rhd-req">*</span>
				</label>
				<input
					id="rhd-circle"
					type="text"
					class="rhd-input"
					list="rhd-circle-options"
					maxlength="120"
					:required="mode === 'create'"
					:value="modelValue.road_circle"
					placeholder="Select or type Road Circle"
					@input="onCircleInput($event.target.value)"
				>
				<datalist id="rhd-circle-options">
					<option v-for="c in filteredCircles" :key="c.id" :value="c.name" />
				</datalist>
				<p v-if="mode === 'create' && isCustomCircle" class="rhd-custom-notice">
					Custom Circle not in official RHD catalog. Verify spelling or ask an Administrator to add it.
				</p>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-division">
					Road Division <span v-if="mode === 'create'" class="rhd-req">*</span>
				</label>
				<input
					id="rhd-division"
					type="text"
					class="rhd-input"
					list="rhd-division-options"
					maxlength="120"
					:required="mode === 'create'"
					:value="modelValue.road_division"
					placeholder="Select or type Road Division"
					@input="updateField('road_division', $event.target.value)"
				>
				<datalist id="rhd-division-options">
					<option v-for="d in filteredDivisions" :key="d.id" :value="d.name" />
				</datalist>
				<p v-if="mode === 'create' && isCustomDivision" class="rhd-custom-notice">
					Custom Division not in official RHD catalog. Verify spelling or ask an Administrator to add it.
				</p>
			</div>
		</div>

		<!-- Road Class, Road Number, Chainage km + m, Structure Type -->
		<div class="rhd-grid rhd-grid--4">
			<div class="rhd-field">
				<label class="rhd-label" for="rhd-road-class">
					Road Class <span v-if="mode === 'create'" class="rhd-req">*</span>
				</label>
				<select
					id="rhd-road-class"
					class="rhd-select"
					:required="mode === 'create'"
					:value="modelValue.road_class"
					@change="updateField('road_class', $event.target.value)"
				>
					<option v-if="mode === 'search'" value="">Any Class</option>
					<option
						v-for="rc in roadClassOptions"
						:key="rc.value"
						:value="rc.value"
					>
						{{ rc.label }}
					</option>
				</select>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-road-number">
					Road Number <span v-if="mode === 'create'" class="rhd-req">*</span>
				</label>
				<input
					id="rhd-road-number"
					type="text"
					class="rhd-input"
					list="rhd-road-number-options"
					maxlength="40"
					:required="mode === 'create'"
					:value="modelValue.road_number"
					placeholder="e.g. N-5 or 5"
					@input="onRoadNumberInput($event.target.value)"
				>
				<datalist id="rhd-road-number-options">
					<option
						v-for="r in filteredRoads"
						:key="r.id"
						:value="r.road_number"
					>
						{{ r.road_name }}
					</option>
				</datalist>
				<p v-if="mode === 'create' && isCustomRoadNumber" class="rhd-custom-notice">
					Custom Road Number not in RHD catalog. Verify or ask an Administrator to register it.
				</p>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-chainage-km">
					Chainage (km + m) <span v-if="mode === 'create'" class="rhd-req">*</span>
				</label>
				<div class="rhd-chainage-row">
					<input
						id="rhd-chainage-km"
						type="number"
						min="0"
						step="1"
						class="rhd-input"
						:required="mode === 'create'"
						:value="modelValue.chainage_km"
						placeholder="km"
						@input="updateField('chainage_km', $event.target.value)"
					>
					<span class="rhd-chainage-plus">+</span>
					<input
						id="rhd-chainage-m"
						type="number"
						min="0"
						max="999"
						step="1"
						class="rhd-input"
						:required="mode === 'create'"
						:value="modelValue.chainage_m"
						placeholder="000"
						@input="updateField('chainage_m', $event.target.value)"
					>
				</div>
				<span v-if="formattedChainagePreview" class="rhd-hint">
					Formatted: <strong>{{ formattedChainagePreview }}</strong>
				</span>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-structure-type">
					Structure Type <span v-if="mode === 'create'" class="rhd-req">*</span>
				</label>
				<select
					id="rhd-structure-type"
					class="rhd-select"
					:required="mode === 'create'"
					:value="modelValue.structure_type"
					@change="updateField('structure_type', $event.target.value)"
				>
					<option v-if="mode === 'search'" value="">Any Type</option>
					<option
						v-for="st in structureTypeOptions"
						:key="st.value"
						:value="st.value"
					>
						{{ st.label }}
					</option>
				</select>
			</div>
		</div>

		<!-- Engineering Metadata: Phase (search), GPS, Year, Drawing No., Note No. -->
		<div class="rhd-grid rhd-grid--5">
			<div v-if="mode === 'search'" class="rhd-field">
				<label class="rhd-label" for="rhd-phase">Phase</label>
				<select
					id="rhd-phase"
					class="rhd-select"
					:value="modelValue.phase_number"
					@change="updateField('phase_number', $event.target.value)"
				>
					<option value="">Any Phase</option>
					<option value="1">Phase 1</option>
					<option value="2">Phase 2</option>
					<option value="3">Phase 3</option>
				</select>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-gps-easting">GPS Easting</label>
				<input
					id="rhd-gps-easting"
					type="text"
					class="rhd-input"
					maxlength="40"
					:value="modelValue.gps_easting"
					placeholder="e.g. 90.4125"
					@input="updateField('gps_easting', $event.target.value)"
				>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-gps-northing">GPS Northing</label>
				<input
					id="rhd-gps-northing"
					type="text"
					class="rhd-input"
					maxlength="40"
					:value="modelValue.gps_northing"
					placeholder="e.g. 23.8103"
					@input="updateField('gps_northing', $event.target.value)"
				>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-year">Year</label>
				<input
					id="rhd-year"
					type="number"
					min="1950"
					max="2100"
					step="1"
					class="rhd-input"
					:value="modelValue.entry_year"
					placeholder="e.g. 2026"
					@input="updateField('entry_year', $event.target.value)"
				>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-drawing-no">Drawing No.</label>
				<input
					id="rhd-drawing-no"
					type="text"
					class="rhd-input"
					maxlength="120"
					:value="modelValue.drawing_no"
					placeholder="e.g. BDD-1/N5/2026/04"
					@input="updateField('drawing_no', $event.target.value)"
				>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-note-no">Note No.</label>
				<input
					id="rhd-note-no"
					type="text"
					class="rhd-input"
					maxlength="120"
					:value="modelValue.note_no"
					placeholder="e.g. N-2026-118"
					@input="updateField('note_no', $event.target.value)"
				>
			</div>

			<div class="rhd-field">
				<label class="rhd-label" for="rhd-struct-name">Name of the Structure</label>
				<input
					id="rhd-struct-name"
					type="text"
					class="rhd-input"
					maxlength="120"
					:value="modelValue.struct_name"
					placeholder="e.g. Turag River Bridge"
					@input="updateField('struct_name', $event.target.value)"
				>
			</div>
		</div>

		<div v-if="mode === 'search'" class="rhd-search-bar-actions">
			<NcButton type="primary" native-type="submit">
				Search Archive
			</NcButton>
			<NcButton type="secondary" native-type="button" @click="$emit('reset')">
				Reset Filters
			</NcButton>
		</div>
	</div>
</template>

<script setup>
import { computed } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'

const props = defineProps({
	modelValue: {
		type: Object,
		required: true,
	},
	catalog: {
		type: Object,
		default: () => ({ zones: [], roads: [], dropdowns: {} }),
	},
	mode: {
		type: String,
		default: 'create', // 'create' | 'search'
	},
	rootOptions: {
		type: Array,
		default: () => [],
	},
})

const emit = defineEmits(['update:modelValue', 'reset'])

const updateField = (key, value) => {
	emit('update:modelValue', {
		...props.modelValue,
		[key]: value,
	})
}

const zonesList = computed(() => props.catalog?.zones || [])

const selectedZoneObj = computed(() => {
	const name = (props.modelValue.road_zone || '').trim().toLowerCase()
	if (!name) return null
	return zonesList.value.find((z) => z.name.toLowerCase() === name) || null
})

const allCircles = computed(() => {
	const list = []
	for (const z of zonesList.value) {
		for (const c of z.circles || []) {
			list.push(c)
		}
	}
	return list
})

const filteredCircles = computed(() => {
	if (selectedZoneObj.value) {
		return selectedZoneObj.value.circles || []
	}
	return allCircles.value
})

const selectedCircleObj = computed(() => {
	const name = (props.modelValue.road_circle || '').trim().toLowerCase()
	if (!name) return null
	return filteredCircles.value.find((c) => c.name.toLowerCase() === name) || null
})

const allDivisions = computed(() => {
	const list = []
	for (const c of allCircles.value) {
		for (const d of c.divisions || []) {
			list.push(d)
		}
	}
	return list
})

const filteredDivisions = computed(() => {
	if (selectedCircleObj.value) {
		return selectedCircleObj.value.divisions || []
	}
	if (selectedZoneObj.value) {
		const list = []
		for (const c of selectedZoneObj.value.circles || []) {
			for (const d of c.divisions || []) {
				list.push(d)
			}
		}
		return list
	}
	return allDivisions.value
})

const selectedDivisionObj = computed(() => {
	const name = (props.modelValue.road_division || '').trim().toLowerCase()
	if (!name) return null
	return filteredDivisions.value.find((d) => d.name.toLowerCase() === name) || null
})

const roadClassOptions = computed(() => {
	const list = props.catalog?.dropdowns?.road_class || []
	if (list.length > 0) return list
	return [
		{ value: 'N', label: 'N - National Highway' },
		{ value: 'R', label: 'R - Regional Highway' },
		{ value: 'Z', label: 'Z - Zilla Road' },
	]
})

const structureTypeOptions = computed(() => {
	const list = props.catalog?.dropdowns?.structure_type || []
	if (list.length > 0) return list
	return [
		{ value: 'Bridge', label: 'Bridge' },
		{ value: 'Culvert', label: 'Culvert' },
		{ value: 'Others', label: 'Others' },
	]
})

const filteredRoads = computed(() => {
	const roads = props.catalog?.roads || []
	const rc = (props.modelValue.road_class || '').trim().toUpperCase()
	const divId = selectedDivisionObj.value?.id || null

	let subset = rc ? roads.filter((r) => r.road_class === rc) : roads
	if (divId) {
		const divRoads = subset.filter((r) => r.division_id === divId)
		const otherRoads = subset.filter((r) => r.division_id !== divId)
		subset = [...divRoads, ...otherRoads]
	}
	return subset.slice(0, 300)
})

const isCustomZone = computed(() => {
	const val = (props.modelValue.road_zone || '').trim()
	return val !== '' && !selectedZoneObj.value
})

const isCustomCircle = computed(() => {
	const val = (props.modelValue.road_circle || '').trim()
	return val !== '' && !selectedCircleObj.value
})

const isCustomDivision = computed(() => {
	const val = (props.modelValue.road_division || '').trim()
	return val !== '' && !selectedDivisionObj.value
})

const isCustomRoadNumber = computed(() => {
	const val = (props.modelValue.road_number || '').trim()
	if (!val) return false
	const rc = (props.modelValue.road_class || '').trim().toUpperCase()
	const normalized = rc && !val.toUpperCase().startsWith(rc + '-') ? `${rc}-${val}` : val
	const roads = props.catalog?.roads || []
	return !roads.some((r) => r.road_number.toLowerCase() === normalized.toLowerCase())
})

const formattedChainagePreview = computed(() => {
	const km = props.modelValue.chainage_km
	const m = props.modelValue.chainage_m
	if (km === '' || km === null || km === undefined || m === '' || m === null || m === undefined) {
		return ''
	}
	const kmInt = parseInt(km, 10)
	const mInt = parseInt(m, 10)
	if (Number.isNaN(kmInt) || Number.isNaN(mInt) || kmInt < 0 || mInt < 0 || mInt > 999) {
		return ''
	}
	return `${kmInt}+${String(mInt).padStart(3, '0')}`
})

const onZoneInput = (val) => {
	const next = { ...props.modelValue, road_zone: val }
	// If user picked a known zone whose circles do not contain current circle, clear circle/division
	const zObj = zonesList.value.find((z) => z.name.toLowerCase() === val.trim().toLowerCase())
	if (zObj && next.road_circle) {
		const validCircle = (zObj.circles || []).some(
			(c) => c.name.toLowerCase() === next.road_circle.trim().toLowerCase(),
		)
		if (!validCircle) {
			next.road_circle = ''
			next.road_division = ''
		}
	}
	emit('update:modelValue', next)
}

const onCircleInput = (val) => {
	const next = { ...props.modelValue, road_circle: val }
	const cObj = filteredCircles.value.find((c) => c.name.toLowerCase() === val.trim().toLowerCase())
	if (cObj && next.road_division) {
		const validDiv = (cObj.divisions || []).some(
			(d) => d.name.toLowerCase() === next.road_division.trim().toLowerCase(),
		)
		if (!validDiv) {
			next.road_division = ''
		}
	}
	emit('update:modelValue', next)
}

const onRoadNumberInput = (val) => {
	const next = { ...props.modelValue, road_number: val }
	// Auto-sync Road Class if user picks a catalog road like "R-310" or "Z-1042"
	const match = val.trim().match(/^([A-Za-z]+)-/)
	if (match) {
		const prefix = match[1].toUpperCase()
		if (roadClassOptions.value.some((rc) => rc.value === prefix)) {
			next.road_class = prefix
		}
	}
	emit('update:modelValue', next)
}
</script>

<style scoped>
.rhd-criteria-form {
	display: flex;
	flex-direction: column;
	gap: 14px;
}

.rhd-grid {
	display: grid;
	gap: 12px;
}

.rhd-grid--2 {
	grid-template-columns: repeat(2, minmax(0, 1fr));
}

.rhd-grid--3 {
	grid-template-columns: repeat(3, minmax(0, 1fr));
}

.rhd-grid--4 {
	grid-template-columns: repeat(4, minmax(0, 1fr));
}

.rhd-grid--5 {
	grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
}

@media (max-width: 900px) {
	.rhd-grid--2,
	.rhd-grid--3,
	.rhd-grid--4 {
		grid-template-columns: 1fr;
	}
}

.rhd-field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.rhd-label {
	font-size: 13px;
	font-weight: 600;
	color: var(--color-main-text);
}

.rhd-req {
	color: var(--color-error, #c92a2a);
}

.rhd-input,
.rhd-select {
	width: 100%;
	height: 38px;
	padding: 6px 10px;
	border: 1px solid var(--color-border-dark, #94a3b8);
	border-radius: var(--border-radius, 6px);
	background: var(--color-main-background, #ffffff);
	color: var(--color-main-text, #1e293b);
	font-size: 14px;
	box-sizing: border-box;
}

.rhd-input:focus,
.rhd-select:focus {
	outline: none;
	border-color: var(--color-primary-element, #00679e);
	box-shadow: 0 0 0 2px rgba(0, 103, 158, 0.18);
}

.rhd-radio-group {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.rhd-radio-pill {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 7px 14px;
	border: 1px solid var(--color-border-dark, #94a3b8);
	border-radius: 6px;
	cursor: pointer;
	font-size: 13px;
	font-weight: 500;
	background: var(--color-main-background, #ffffff);
	color: var(--color-main-text);
}

.rhd-radio-pill.is-active {
	border-color: var(--color-primary-element, #00679e);
	background: var(--color-primary-element-light, #e6f2f8);
	color: var(--color-primary-element-text-dark, #004c75);
	font-weight: 600;
}

.rhd-chainage-row {
	display: grid;
	grid-template-columns: 1fr auto 1fr;
	align-items: center;
	gap: 6px;
}

.rhd-chainage-plus {
	font-weight: 700;
	color: var(--color-text-maxcontrast, #475569);
}

.rhd-hint {
	font-size: 12px;
	color: var(--color-text-maxcontrast, #475569);
}

.rhd-custom-notice {
	margin: 2px 0 0;
	padding: 4px 8px;
	border-left: 3px solid #b45309;
	background: #fef3c7;
	color: #78350f;
	font-size: 12px;
	line-height: 1.35;
	border-radius: 2px;
}

.rhd-search-bar-actions {
	display: flex;
	gap: 10px;
	padding-top: 4px;
}
</style>
