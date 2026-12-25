<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->
<!--
 DialogMissingFields: the "Fill in: ..." line of a hand-built dialog, naming
 the required fields still empty while its primary button is disabled, as
 CnFormDialog does for a schema form. A live region, so a screen-reader user
 hears what is missing without moving focus (WCAG 3.3.1, 4.1.3). The element
 stays in place (and visible) while empty, so the region is in the
 accessibility tree before its text changes.
 @spec openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md
-->
<template>
	<p
		class="dialog-missing-fields"
		aria-live="polite"
		data-testid="dialog-missing-fields">
		{{ text }}
	</p>
</template>

<script>
import { missingFieldsLine } from './dialogBodies.js'

export default {
	name: 'DialogMissingFields',

	props: {
		/** The labels of the required fields still empty, in form order. */
		fields: { type: Array, default: () => [] },
	},

	computed: {
		/**
		 * @return {string} The line, or '' when nothing is missing.
		 * @spec openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md
		 */
		text() {
			return missingFieldsLine(this.fields, (fields) =>
				this.t('learniq', 'Fill in: {fields}', { fields }, undefined, {
					escape: false,
				}),
			)
		},
	},
}
</script>

<style scoped>
.dialog-missing-fields {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
}
</style>
