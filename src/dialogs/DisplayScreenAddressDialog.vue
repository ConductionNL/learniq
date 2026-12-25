<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->
<!--
 DisplayScreenAddressDialog: the display screen's "Address" header action
 (timetabling-display-screens). nextcloud-vue's CnSecretAddressCard in its
 dialog over the screen's token and revoke routes: a new address is shown
 once, the server keeps only its hash, and a revoke stops it at once.
 @spec openspec/specs/personal-timetable/spec.md#requirement-an-administrator-sets-up-a-display-screen
-->
<template>
	<CnSecretAddressCard
		dialog
		title="Screen address"
		:objectId="objectId"
		createUrl="/apps/learniq/api/display-screens/{objectId}/token"
		revokeUrl="/apps/learniq/api/display-screens/{objectId}/revoke"
		revokeMethod="POST"
		addressPath="address"
		:texts="texts"
		@close="$emit('close')" />
</template>

<script>
import { CnSecretAddressCard } from '@conduction/nextcloud-vue'

export default {
	name: 'DisplayScreenAddressDialog',

	components: {
		CnSecretAddressCard,
	},

	props: {
		/** The display screen's uuid. */
		objectId: {
			type: String,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return {
			// Source strings; the card translates them through CnAppRoot.
			texts: {
				intro: "Open this address in the browser of the screen. It needs no account and shows today's lessons and changes without names of learners.",
				shownOnce:
					"This address is shown once. Copy it into the screen's browser now.",

				revoked:
					'The address was revoked. The screen shows nothing until you create a new address.',

				createLabel: 'Create address',
				revokeLabel: 'Revoke address',
			},
		}
	},
}
</script>
