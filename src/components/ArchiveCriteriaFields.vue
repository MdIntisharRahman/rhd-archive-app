<template>
	<div class="rhd-criteria-form">
		<!-- Search-only top bar: Free-text keyword + Archive Root filter -->
		<div v-if="mode === 'search'" class="rhd-grid rhd-grid--2">
			<label class="rhd-field-label">
				<span class="rhd-label-text">Quick Keyword Search</span>
				<input
					id="rhd-keyword"
					type="text"
					class="rhd-input"
					:value="modelValue.q"
					placeholder="Search project, package, zone, road, drawing no., note no., structure name..."
					@input="updateField('q', $event.target.value)"
				>
			</label>

			<label v-if="rootOptions.length > 1" class="rhd-field-label">
				<span class="rhd-label-text">Archive Root</span>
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
			</label>
		</div>

		<!-- Work Mode selector -->
		<div class="rhd-field-group">
			<span class="rhd-label-text">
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
			<label class="rhd-field-label">
				<span class="rhd-label-text">
					Project Name <span v-if="mode === 'create' && modelValue.work_mode === 'project'" class="rhd-req">*</span>
				</span>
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
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">
					Package No. <span v-if="mode === 'create' && modelValue.work_mode === 'project'" class="rhd-req">*</span>
				</span>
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
			</label>
		</div>

		<!-- Road Hierarchy: Zone, Circle, Division (from RHD Catalog DB with custom-value reminder) -->
		<div class="rhd-grid rhd-grid--3">
			<label class="rhd-field-label">
				<span class="rhd-label-text">
					Road Zone <span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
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
				<span v-if="mode === 'create' && isCustomZone" class="rhd-custom-notice">
					Custom Zone not in official RHD catalog. Verify spelling or ask an Administrator to add it.
				</span>
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">
					Road Circle <span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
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
				<span v-if="mode === 'create' && isCustomCircle" class="rhd-custom-notice">
					Custom Circle not in official RHD catalog. Verify spelling or ask an Administrator to add it.
				</span>
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">
					Road Division <span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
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
				<span v-if="mode === 'create' && isCustomDivision" class="rhd-custom-notice">
					Custom Division not in official RHD catalog. Verify spelling or ask an Administrator to add it.
				</span>
			</label>
		</div>

		<!-- Road Class, Road Number, Chainage km + m, Structure Type -->
		<div class="rhd-grid rhd-grid--4">
			<label class="rhd-field-label">
				<span class="rhd-label-text">
					Road Class <span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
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
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">
					Road Number <span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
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
				<span v-if="mode === 'create' && isCustomRoadNumber" class="rhd-custom-notice">
					Custom Road Number not in RHD catalog. Verify or ask an Administrator to register it.
				</span>
			</label>

			<div class="rhd-field-group">
				<span class="rhd-label-text">
					Chainage (km + m) <span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
				<div class="rhd-chainage-row">
					<label class="rhd-chainage-sublabel">
						<span class="rhd-sr-only">Chainage (km)</span>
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
					</label>
					<span class="rhd-chainage-plus">+</span>
					<label class="rhd-chainage-sublabel">
						<span class="rhd-sr-only">Chainage (m)</span>
						<input
							id="rhd-chainage-m"
							type="number"
							min="0"
							max="999"
							step="1"
							class="rhd-input"
							:required="mode === 'create'"
							:value="modelValue.chainage_m"
							placeholder="m"
							@input="updateField('chainage_m', $event.target.value)"
						>
					</label>
				</div>
				<span v-if="formattedChainagePreview" class="rhd-hint">
					Formatted: <strong>{{ formattedChainagePreview }}</strong>
				</span>
			</div>

			<label class="rhd-field-label">
				<span class="rhd-label-text">
					Structure Type <span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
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
			</label>
		</div>

		<!-- Engineering Metadata: Phase (search), GPS, Year, Drawing No., Note No., Name of the Structure -->
		<div class="rhd-grid rhd-grid--3">
			<label v-if="mode === 'search'" class="rhd-field-label">
				<span class="rhd-label-text">Phase</span>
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
					<option value="4">Phase 4</option>
					<option value="5">Phase 5</option>
				</select>
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">GPS Easting
					<span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
				<input
					id="rhd-gps-easting"
					type="text"
					class="rhd-input"
					maxlength="40"
					:required="mode === 'create'"
					:value="modelValue.gps_easting"
					placeholder="e.g. 90.4125"
					@input="updateField('gps_easting', $event.target.value)"
				>
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">GPS Northing
					<span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
				<input
					id="rhd-gps-northing"
					type="text"
					class="rhd-input"
					maxlength="40"
					:required="mode === 'create'"
					:value="modelValue.gps_northing"
					placeholder="e.g. 23.8103"
					@input="updateField('gps_northing', $event.target.value)"
				>
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">Year
					<span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
				<input
					id="rhd-year"
					type="number"
					min="1950"
					max="2100"
					step="1"
					class="rhd-input"
					:required="mode === 'create'"
					:value="modelValue.entry_year"
					placeholder="e.g. 2026"
					@input="updateField('entry_year', $event.target.value)"
				>
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">Drawing No.
					<span v-if="mode === 'create'" class="rhd-req">*</span>
				</span>
				<input
					id="rhd-drawing-no"
					type="text"
					class="rhd-input"
					maxlength="120"
					:required="mode === 'create'"
					:value="modelValue.drawing_no"
					placeholder="e.g. BDD-1/N5/2026/04"
					@input="updateField('drawing_no', $event.target.value)"
				>
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">Note No.</span>
				<input
					id="rhd-note-no"
					type="text"
					class="rhd-input"
					maxlength="120"
					:value="modelValue.note_no"
					placeholder="e.g. N-2026-118"
					@input="updateField('note_no', $event.target.value)"
				>
			</label>

			<label class="rhd-field-label">
				<span class="rhd-label-text">Name of the Structure</span>
				<input
					id="rhd-struct-name"
					type="text"
					class="rhd-input"
					maxlength="120"
					:value="modelValue.struct_name"
					placeholder="e.g. Turag River Bridge"
					@input="updateField('struct_name', $event.target.value)"
				>
			</label>
		</div>

		<div v-if="mode === 'search'" class="rhd-search-bar-actions">
			<button type="submit" class="rhd-form-btn rhd-form-btn--primary">
				Search Archive
			</button>
			<button type="button" class="rhd-form-btn rhd-form-btn--secondary" @click="$emit('reset')">
				Reset Filters
			</button>
		</div>
	</div>
</template>

<script setup>
import { computed } from 'vue'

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
	gap: 20px;
	color-scheme: light;
}

.rhd-grid {
	display: grid;
	gap: 18px 20px;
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

@media (max-width: 960px) {
	.rhd-grid--2,
	.rhd-grid--3,
	.rhd-grid--4 {
		grid-template-columns: 1fr;
	}
}

.rhd-field-label,
.rhd-field-group {
	display: flex;
	flex-direction: column;
	gap: 7px;
	margin: 0;
}

.rhd-label-text {
	font-size: 13px;
	font-weight: 600;
	color: #1e293b;
	letter-spacing: 0.01em;
}

.rhd-req {
	color: #dc2626;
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

.rhd-input,
.rhd-select {
	width: 100%;
	height: 42px;
	padding: 8px 12px;
	border: 1px solid #cbd5e1;
	border-radius: 0;
	background: #ffffff;
	color: #0f172a;
	font-size: 14px;
	box-sizing: border-box;
	transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.rhd-input::placeholder {
	color: #64748b;
}

.rhd-input:focus,
.rhd-select:focus {
	outline: none;
	border-color: #00679e;
	box-shadow: 0 0 0 3px rgba(0, 103, 158, 0.15);
}

.rhd-radio-group {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
}

.rhd-radio-pill {
	display: inline-flex;
	align-items: center;
	gap: 7px;
	padding: 0px 27px;
	border: 1px solid #cbd5e1;
	border-radius: 0;
	cursor: pointer;
	font-size: 13px;
	font-weight: 500;
	background: #ffffff;
	color: #1e293b;
	transition: background-color 0.15s ease, border-color 0.15s ease;
}

.rhd-radio-pill:hover {
	background: #f1f5f9;
	border-color: #94a3b8;
}

.rhd-radio-pill.is-active {
	border-color: #38bdf8;
	background: #e0f2fe;
	color: #0369a1;
	font-weight: 600;
}

.rhd-chainage-row {
	display: grid;
	grid-template-columns: 1fr auto 1fr;
	align-items: center;
	gap: 8px;
}

.rhd-chainage-sublabel {
	display: block;
	margin: 0;
}

.rhd-chainage-plus {
	font-weight: 700;
	color: #475569;
}

.rhd-hint {
	font-size: 12px;
	color: #475569;
}

.rhd-custom-notice {
	margin-top: 2px;
	padding: 5px 9px;
	border-left: 3px solid #b45309;
	background: #fef3c7;
	color: #78350f;
	font-size: 12px;
	line-height: 1.35;
	/* border-radius: 2px; */
}

.rhd-search-bar-actions {
	display: flex;
	gap: 12px;
	padding-top: 6px;
}

.rhd-form-btn {
	height: 40px;
	padding: 0 18px;
	border-radius: 0;
	font-size: 13px;
	font-weight: 600;
	cursor: pointer;
	border: 1px solid transparent;
	transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.rhd-form-btn--primary {
	background: #0284c7;
	border-color: #0284c7;
	color: #ffffff;
}

.rhd-form-btn--primary:hover {
	background: #0369a1;
	border-color: #0369a1;
}

.rhd-form-btn--secondary {
	background: #ffffff;
	border-color: #94a3b8;
	color: #334155;
}

.rhd-form-btn--secondary:hover {
	background: #e2e8f0;
	border-color: #64748b;
	color: #0f172a;
}
</style>
