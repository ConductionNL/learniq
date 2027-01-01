<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!-- Dashboard manage-courses widget: top-N courses with lifecycle status. -->
<!-- @visual exclude Dashboard card rendered on the role dashboard pages (manage courses); the visual surface is the role dashboard page, which carries the baseline. -->
<template>
	<ManageListWidget
		schema="Course"
		:schemaLabel="t('learniq', 'course')"
		:columns="['name', 'lifecycle']"
		indexRoute="/courses"
		:limit="6" />
</template>

<script>
import ManageListWidget from './ManageListWidget.vue'

export default {
	name: 'ManageCoursesWidget',
	components: { ManageListWidget },
}
</script>
