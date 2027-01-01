<!--
SPDX-License-Identifier: EUPL-1.2
Copyright (C) 2027 Conduction B.V.

The "Record result" row action of the accessibility statement page. A manifest
row action hands a modal only its row, so this dialog reads what
CriterionResultDialog needs itself: the published statement, its known
limitations and the stored result of the row's criterion. It then shows that
dialog, and closes when it is saved or closed.

@spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md
@spec openspec/changes/governance-wcag-evidence-report/specs/accessibility-evidence/spec.md#requirement-per-criterion-conformance-record
-->
<template>
	<CriterionResultDialog
		v-if="ready"
		:row="object"
		:record="record"
		:statement="statement"
		:limitations="limitations"
		:objectType="RESULT_TYPE"
		@close="$emit('close')"
		@saved="$emit('close')" />
</template>

<script>
import { useObjectStore } from '@conduction/nextcloud-vue'
import CriterionResultDialog from './CriterionResultDialog.vue'
import { recordFor } from '../utils/conformance.js'
import { collectionOrEmpty } from '../utils/storeCollection.js'

const REGISTER = 'learniq'
// Schema slugs as declared in lib/Settings/learniq_register.json (hyphenated).
const STATEMENT_SCHEMA = 'accessibility-statement'
const LIMITATION_SCHEMA = 'accessibility-limitation'
const RESULT_SCHEMA = 'accessibility-criterion-result'
const STATEMENT_TYPE = `${REGISTER}-${STATEMENT_SCHEMA}`
const LIMITATION_TYPE = `${REGISTER}-${LIMITATION_SCHEMA}`
const RESULT_TYPE = `${REGISTER}-${RESULT_SCHEMA}`

export default {
	name: 'CriterionResultRowDialog',

	components: { CriterionResultDialog },

	props: {
		/** The conformance row the action was chosen on (`criterion`, `title`, `level`, `result`). */
		object: { type: Object, required: true },
	},

	emits: ['close'],

	data() {
		return {
			RESULT_TYPE,
			ready: false,
			statement: null,
			limitations: [],
			record: null,
		}
	},

	async mounted() {
		await this.load()
	},

	methods: {
		/**
		 * Read the published statement, its limitations and the criterion's stored
		 * result, then show the dialog. Without a published statement there is
		 * nothing to record against, so the dialog closes again.
		 *
		 * @return {Promise<void>}
		 */
		async load() {
			const store = useObjectStore()
			if (typeof store.registerObjectType === 'function') {
				store.registerObjectType(STATEMENT_TYPE, STATEMENT_SCHEMA, REGISTER)
				store.registerObjectType(LIMITATION_TYPE, LIMITATION_SCHEMA, REGISTER)
				store.registerObjectType(RESULT_TYPE, RESULT_SCHEMA, REGISTER)
			}
			const statements = await collectionOrEmpty(store, {
				type: STATEMENT_TYPE,
				query: { lifecycle: 'published', _limit: 1 },
			})
			if (statements.length === 0) {
				this.$emit('close')
				return
			}
			this.statement = statements[0]
			const statementId = this.statement.id ?? this.statement['@self']?.id
			this.limitations = await collectionOrEmpty(store, {
				type: LIMITATION_TYPE,
				query: { accessibilityStatementId: statementId },
			})
			const records = await collectionOrEmpty(store, {
				type: RESULT_TYPE,
				query: { accessibilityStatementId: statementId },
			})
			this.record = recordFor(this.object.criterion, records)
			this.ready = true
		},
	},
}
</script>
