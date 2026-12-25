<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!-- Dashboard manage-programmes widget: top-N programmes with lifecycle status. -->
<!-- @visual exclude Dashboard card rendered inside LearniqDashboards (manage programmes); the visual surface is LearniqDashboards, which carries the baseline. -->
<template>
	<ManageListWidget
		schema="Programme"
		:schemaLabel="t('learniq', 'programme')"
		:columns="['name', 'lifecycle']"
		indexRoute="/curriculum/programmes"
		:limit="6" />
</template>

<script>
import ManageListWidget from './ManageListWidget.vue'

export default {
	name: 'ManageProgrammesWidget',
	components: { ManageListWidget },
}
</script>
