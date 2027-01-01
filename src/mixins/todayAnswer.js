// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// A Today card's answer: the one the page passes in `today`, or, on a
// declared dashboard page that passes none, the one the card reads itself
// (learniq#4154). Shared by PlannerTodayWidget and AdministrationTodayWidget.

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The mixin for a card whose answer comes from `url`.
 *
 * @param {string} url The endpoint below the instance root, such as /apps/learniq/api/course-days/today.
 * @return {object} The mixin: prop `today`, computed `answer`, method `load`.
 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
 */
export function todayAnswer(url) {
	return {
		props: {
			/** The endpoint's answer, when the page read it; null otherwise. */
			today: { type: Object, default: null },
		},

		/**
		 * The answer this card read itself.
		 *
		 * @return {{loaded: (object|null)}} The state.
		 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
		 */
		data() {
			return { loaded: null }
		},

		computed: {
			/**
			 * The answer the card reads: the page's, else the one it read.
			 *
			 * @return {object|null} The answer.
			 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
			 */
			answer() {
				return this.today ?? this.loaded
			},
		},

		/**
		 * Read the endpoint when the page gave no answer.
		 *
		 * @return {void}
		 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
		 */
		mounted() {
			if (this.today === null) {
				this.load()
			}
		},

		methods: {
			/**
			 * Read the endpoint once. A refusal leaves the card empty; the
			 * page's visibleWhen keeps it off for a reader it refuses.
			 *
			 * @return {Promise<void>}
			 * @spec openspec/specs/dashboard/spec.md#requirement-per-role-group-gated-dashboard-menu-items
			 */
			async load() {
				try {
					const response = await axios.get(generateUrl(url))
					this.loaded = response.data && typeof response.data === 'object' ? response.data : null
				} catch {
					this.loaded = null
				}
			},
		},
	}
}
