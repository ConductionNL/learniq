<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2027 Conduction B.V. -->
<!--
 AccessibilityConformance: the conformance per WCAG criterion on the declared
 AccessibilityStatement page. Reads the criteria the endpoint source attached
 to the statement record; admins and compliance officers record a criterion
 result through CriterionResultDialog, after which the criteria are read again.
-->
<template>
	<section class="accessibility-conformance">
		<h3>{{ t('learniq', 'Conformance per WCAG criterion') }}</h3>
		<p class="accessibility-conformance__summary">
			{{
				t(
					'learniq',
					'{pass} pass, {fail} fail, {notApplicable} not applicable, {notTested} not tested, of {total} criteria.',
					{
						pass: summary.pass,
						fail: summary.fail,
						notApplicable: summary['not-applicable'],
						notTested: summary['not-tested'],
						total: summary.total,
					},
				)
			}}
		</p>
		<table class="accessibility-conformance__table">
			<thead>
				<tr>
					<th scope="col">{{ t('learniq', 'WCAG criterion') }}</th>
					<th scope="col">{{ t('learniq', 'Level') }}</th>
					<th scope="col">{{ t('learniq', 'Result') }}</th>
					<th scope="col">{{ t('learniq', 'Method') }}</th>
					<th scope="col">{{ t('learniq', 'Evidence reference') }}</th>
					<th scope="col">{{ t('learniq', 'Tested on') }}</th>
					<th scope="col">{{ t('learniq', 'Known limitation') }}</th>
					<th v-if="canEdit" scope="col">
						<span class="hidden-visually">{{ t('learniq', 'Actions') }}</span>
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="row in criteria" :key="row.criterion">
					<td>{{ row.criterion }} {{ row.title }}</td>
					<td>{{ row.level }}</td>
					<td>{{ resultLabel(row.result) }}</td>
					<td>{{ row.method }}</td>
					<td>
						<a
							v-if="isLink(row.evidenceReference)"
							:href="row.evidenceReference"
							rel="noopener noreferrer"
							target="_blank">{{ t('learniq', 'Evidence for {criterion}', { criterion: row.criterion }) }}</a>
						<span v-else>{{ row.evidenceReference }}</span>
					</td>
					<td>{{ row.testedOn }}</td>
					<td>{{ row.limitation }}</td>
					<td v-if="canEdit">
						<NcButton
							variant="tertiary"
							:aria-label="t('learniq', 'Record the result of {criterion}', { criterion: row.criterion })"
							@click="editing = row">
							{{ t('learniq', 'Record result') }}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>

		<CriterionResultDialog
			v-if="editing"
			:row="editing"
			:record="recordOf(editing.criterion)"
			:statement="statement"
			:limitations="limitations"
			:objectType="RESULT_TYPE"
			@close="editing = null"
			@saved="onSaved" />
	</section>
</template>

<script>
import { useObjectStore } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import CriterionResultDialog from '../../dialogs/CriterionResultDialog.vue'
import { recordFor, summarise } from '../../utils/conformance.js'
import { sectionObject } from '../../utils/sectionContext.js'
import { collectionOrEmpty } from '../../utils/storeCollection.js'

const REGISTER = 'learniq'
// Schemas are addressed by their declared slug (see learniq_register.json).
const LIMITATION_SCHEMA = 'accessibility-limitation'
const LIMITATION_TYPE = `${REGISTER}-${LIMITATION_SCHEMA}`
const RESULT_SCHEMA = 'accessibility-criterion-result'
const RESULT_TYPE = `${REGISTER}-${RESULT_SCHEMA}`

// The same gate as the Accessibility limitations menu entry.
const EDITOR_ROLES = ['compliance-officer', 'admin']

const RESULT_LABELS = {
	pass: 'Pass',
	fail: 'Fail',
	'not-applicable': 'Not applicable',
	'not-tested': 'Not tested',
}

export default {
	name: 'AccessibilityConformance',

	components: { CriterionResultDialog, NcButton },

	inject: {
		cnSectionContext: { default: null },
	},

	data() {
		return {
			reloaded: null,
			limitations: [],
			records: [],
			editing: null,
			canEdit: EDITOR_ROLES.includes(loadState('learniq', 'primaryRole', 'learner')),
			RESULT_TYPE,
		}
	},

	computed: {
		statement() {
			return sectionObject(this.cnSectionContext)
		},

		statementId() {
			return this.statement?.id ?? this.statement?.['@self']?.id ?? ''
		},

		criteria() {
			return this.reloaded ?? this.statement?.criteria ?? []
		},

		summary() {
			return summarise(this.criteria)
		},
	},

	watch: {
		statementId: {
			immediate: true,
			handler(id) {
				if (id && this.canEdit) {
					this.loadEditorData()
				}
			},
		},
	},

	methods: {
		/**
		 * The limitations and result records the result dialog needs.
		 *
		 * @return {Promise<void>}
		 */
		async loadEditorData() {
			const store = useObjectStore()
			if (typeof store.registerObjectType === 'function') {
				store.registerObjectType(LIMITATION_TYPE, LIMITATION_SCHEMA, REGISTER)
				store.registerObjectType(RESULT_TYPE, RESULT_SCHEMA, REGISTER)
			}
			const query = { accessibilityStatementId: this.statementId }
			this.limitations = await collectionOrEmpty(store, { type: LIMITATION_TYPE, query })
			this.records = await collectionOrEmpty(store, { type: RESULT_TYPE, query })
		},

		resultLabel(result) {
			return this.t('learniq', RESULT_LABELS[result] ?? RESULT_LABELS['not-tested'])
		},

		isLink(reference) {
			return typeof reference === 'string' && /^https?:\/\//.test(reference)
		},

		recordOf(criterion) {
			return recordFor(criterion, this.records)
		},

		/**
		 * After a recorded result, read the criteria and records again.
		 *
		 * @return {Promise<void>}
		 */
		async onSaved() {
			this.editing = null
			const response = await axios.get(generateUrl('/apps/learniq/api/accessibility'))
			this.reloaded = response.data?.criteria ?? this.reloaded
			await this.loadEditorData()
		},
	},
}
</script>

<style scoped lang="scss">
.accessibility-conformance__table {
	width: 100%;
	border-collapse: collapse;

	th,
	td {
		padding: calc(var(--default-grid-baseline, 4px) * 2);
		text-align: start;
		border-bottom: 1px solid var(--color-border);
	}
}
</style>
