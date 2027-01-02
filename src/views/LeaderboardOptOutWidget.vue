<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 LeaderboardOptOutWidget.vue

 The "hide me from this leaderboard" switch of the declared Leaderboard page
 (learniq#4628). The ranking itself is a table widget on the page; this widget
 only reads and writes the caller's own standing opt-out through the existing
 preferences endpoints, which no library widget does.

 @spec openspec/specs/engagement/spec.md#requirement-frontend-surfaces-a-private-points-level-widget-and-one-opt-in-leaderboard-view
-->

<template>
	<div class="leaderboard-opt-out">
		<NcCheckboxRadioSwitch
			type="switch"
			:modelValue="optedOut"
			:disabled="saving"
			@update:modelValue="toggle">
			{{ t('learniq', 'Hide me from this leaderboard') }}
		</NcCheckboxRadioSwitch>
		<p class="leaderboard-opt-out__hint">
			{{
				t(
					'learniq',
					'Your own points and level are always visible to you regardless of this setting.',
				)
			}}
		</p>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { NcCheckboxRadioSwitch } from '@nextcloud/vue'

export const OPT_OUT_PREFERENCE_KEY = 'leaderboardoptout'

export default {
	name: 'LeaderboardOptOutWidget',

	components: {
		NcCheckboxRadioSwitch,
	},

	data() {
		return {
			optedOut: false,
			saving: false,
		}
	},

	/**
	 * @spec openspec/specs/engagement/spec.md#scenario-a-cohort-member-opens-an-active-leaderboard-and-can-opt-out-from-within-it
	 */
	created() {
		this.load()
	},

	methods: {
		/**
		 * The preference URL of the opt-out.
		 *
		 * @return {string}
		 * @spec openspec/specs/engagement/spec.md#scenario-a-cohort-member-opens-an-active-leaderboard-and-can-opt-out-from-within-it
		 */
		url() {
			return generateUrl('/apps/learniq/api/preferences/{key}', {
				key: OPT_OUT_PREFERENCE_KEY,
			})
		},

		/**
		 * Load the caller's own standing opt-out; unreadable counts as not opted out.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/engagement/spec.md#scenario-a-cohort-member-opens-an-active-leaderboard-and-can-opt-out-from-within-it
		 */
		async load() {
			try {
				const response = await axios.get(this.url())
				this.optedOut = !!response.data?.value
			} catch {
				this.optedOut = false
			}
		},

		/**
		 * Save the opt-out; the switch only moves once the save succeeded, and a
		 * failed save says so.
		 *
		 * @param {boolean} value The new opt-out state.
		 * @return {Promise<void>}
		 * @spec openspec/specs/engagement/spec.md#scenario-a-cohort-member-opens-an-active-leaderboard-and-can-opt-out-from-within-it
		 */
		async toggle(value) {
			this.saving = true
			try {
				await axios.put(this.url(), { value: value ? 'true' : '' })
				this.optedOut = value
			} catch {
				showError(this.t('learniq', 'Your choice could not be saved. Please try again.'))
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.leaderboard-opt-out__hint {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	margin-top: 4px;
}
</style>
