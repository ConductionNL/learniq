<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 LaunchPadLinkWidget: the compliance page's way to LaunchPad, for the heavier
 compliance analytics. It opens LaunchPad in a new tab; the address is
 installation-specific, so it is the app's own path.

 @spec openspec/changes/declarative-pages-compliance/specs/dashboard/spec.md#requirement-compliance-overview-is-a-declared-dashboard-page
-->
<template>
	<div class="learniq-launchpad-link">
		<NcButton
			variant="secondary"
			:href="launchPadUrl"
			target="_blank"
			rel="noopener"
			data-testid="compliance-launchpad-link">
			{{ t('learniq', 'View in LaunchPad') }}
		</NcButton>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'

export default {
	name: 'LaunchPadLinkWidget',

	components: { NcButton },

	data() {
		return { launchPadUrl: '/apps/launchpad' }
	},
}
</script>
