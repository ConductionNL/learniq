<!-- SPDX-License-Identifier: EUPL-1.2 -->
<template>
	<CnAdminSettingsShell
		appId="learniq"
		appName="Learniq"
		look="board"
		:title="t('learniq', 'Learniq administration')"
		:tabs="tabs"
		:breadcrumbs="breadcrumbs"
		:breadcrumbNote="t('learniq', 'visible to instance administrators')"
		:appVersion="appVersion"
		:isUpToDate="true"
		:versionTitle="t('learniq', 'Version Information')"
		:versionDescription="
			t('learniq', 'Information about the current Learniq installation')
		"
		docUrl="https://learniq.conduction.nl"
		tabsVariant="underline"
		tabInFragment
		lazyTabs
		@tabChange="activeTab = $event">
		<LearniqSettings v-if="storesReady" />
		<CertificateSettingsSection />

		<template #tab-menu>
			<MenuStructureSection />
		</template>
		<template #tab-example-data>
			<ExampleDataSettingsSection />
		</template>
		<template #tab-data-exchange>
			<DataExchangeSettingsSection />
		</template>
		<template #tab-timetable-exchange>
			<TimetableExchangeSettingsSection />
		</template>
		<template #tab-lti>
			<LtiSettingsSection />
		</template>
		<template #tab-open-material>
			<OpenMaterialSettingsSection />
		</template>
		<template #tab-store>
			<StoreRegistrySettingsSection />
		</template>
		<template #tab-school-calendar>
			<SchoolYearSettingsSection />
		</template>
		<template #tab-exam-board>
			<ExamBoardSettingsSection />
		</template>
		<template #tab-ai-translations>
			<AiTranslationReviewSection />
		</template>
		<template #tab-action-rights>
			<ActionAuthMatrix />
		</template>
	</CnAdminSettingsShell>
</template>

<script>
import { CnAdminSettingsShell } from '@conduction/nextcloud-vue'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'
import ActionAuthMatrix from '../../components/admin/ActionAuthMatrix.vue'
import LearniqSettings from '../LearniqSettings.vue'
import AiTranslationReviewSection from './AiTranslationReviewSection.vue'
import CertificateSettingsSection from './CertificateSettingsSection.vue'
import DataExchangeSettingsSection from './DataExchangeSettingsSection.vue'
import ExamBoardSettingsSection from './ExamBoardSettingsSection.vue'
import ExampleDataSettingsSection from './ExampleDataSettingsSection.vue'
import LtiSettingsSection from './LtiSettingsSection.vue'
import MenuStructureSection from './MenuStructureSection.vue'
import OpenMaterialSettingsSection from './OpenMaterialSettingsSection.vue'
import SchoolYearSettingsSection from './SchoolYearSettingsSection.vue'
import StoreRegistrySettingsSection from './StoreRegistrySettingsSection.vue'
import TimetableExchangeSettingsSection from './TimetableExchangeSettingsSection.vue'
import { initializeStores } from '../../store/store.js'
import { moveLegacyTabToFragment } from './adminTabAddress.js'

export default {
	name: 'AdminRoot',
	components: {
		CnAdminSettingsShell,
		LearniqSettings,
		CertificateSettingsSection,
		DataExchangeSettingsSection,
		ExamBoardSettingsSection,
		ExampleDataSettingsSection,
		StoreRegistrySettingsSection,
		TimetableExchangeSettingsSection,
		LtiSettingsSection,
		OpenMaterialSettingsSection,
		SchoolYearSettingsSection,
		MenuStructureSection,
		AiTranslationReviewSection,
		ActionAuthMatrix,
	},

	data() {
		return {
			storesReady: false,
			appVersion: loadState('learniq', 'version', 'Unknown'),
			activeTab: 'general',
		}
	},

	computed: {
		/**
		 * The admin page's tab strip (hydra ADR-004 Settings, boards
		 * LqSettings, LqAppSettings and LqAdminPermissions). General
		 * comes first and holds the version card and the app settings of
		 * LqAppSettings; every other tab holds one settings section, and
		 * Action rights is the strip's last tab as LqAdminPermissions draws it.
		 * The ids are the address fragment, so they stay once shipped.
		 *
		 * @return {Array<{id: string, label: string}>}
		 * @spec openspec/specs/navigation/spec.md#requirement-the-admin-page-is-one-tabbed-page
		 */
		tabs() {
			return [
				{ id: 'general', label: this.t('learniq', 'General') },
				{ id: 'menu', label: this.t('learniq', 'Menu') },
				{ id: 'example-data', label: this.t('learniq', 'Example data') },
				{ id: 'data-exchange', label: this.t('learniq', 'Data exchange') },
				{
					id: 'timetable-exchange',
					label: this.t('learniq', 'Timetable exchange'),
				},
				{ id: 'lti', label: this.t('learniq', 'LTI tools') },
				{
					id: 'open-material',
					label: this.t('learniq', 'Open learning material'),
				},
				{ id: 'store', label: this.t('learniq', 'Store') },
				{
					id: 'school-calendar',
					label: this.t('learniq', 'School calendar'),
				},
				{ id: 'exam-board', label: this.t('learniq', 'Exam board') },
				{
					id: 'ai-translations',
					label: this.t('learniq', 'AI translations'),
				},
				{
					id: 'action-rights',
					label: this.t('learniq', 'Action authorization'),
				},
			]
		},

		/**
		 * Board LqSettings's path under the title: "Beheerinstellingen /
		 * Learniq / <open tab>". The first crumb goes back to the server's
		 * administration settings.
		 *
		 * @return {Array<{label: string, href?: string}>}
		 * @spec exclude board header path, display only
		 */
		breadcrumbs() {
			const open =
				this.tabs.find((tab) => tab.id === this.activeTab) || this.tabs[0]
			return [
				{
					label: this.t('learniq', 'Administration settings'),
					href: generateUrl('/settings/admin'),
				},
				{ label: 'Learniq' },
				{ label: open.label },
			]
		},
	},

	/**
	 * Turn an old `?tab=<id>` or `#section-<id>` link into `#<id>` before the
	 * shell reads the fragment, then initialise the Pinia stores at boot
	 * before rendering settings.
	 *
	 * @return {Promise<void>}
	 * @spec openspec/specs/navigation/spec.md#requirement-the-admin-page-is-one-tabbed-page
	 */
	async created() {
		const moved = moveLegacyTabToFragment(
			typeof window === 'undefined' ? null : window,
			this.tabs.map((tab) => tab.id),
		)
		if (moved !== '') {
			this.activeTab = moved
		}
		await initializeStores()
		this.storesReady = true
	},
}
</script>

<style scoped>
/* WCAG 1.4.1 (axe link-in-text-block): the shell's support footer colours its
   mail links only (primary on max-contrast text, 1.14:1), so they get the
   underline that sets a link apart without colour. Remove once
   CnAdminSettingsShell underlines .cn-support-info links itself. */
:deep(.cn-support-info a) {
	text-decoration: underline;
}
</style>
