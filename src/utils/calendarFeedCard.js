// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.

/**
 * Props for nextcloud-vue's CnSecretAddressCard over the personal calendar
 * feed (attendance-timetable-calendar-feed): the timetable page's dialog and
 * the user settings section use the same card. The texts are source strings;
 * the card translates them through CnAppRoot's translate.
 *
 * @param {string} role The caller's primary role (`learner` reads simpler words).
 * @return {object} CnSecretAddressCard props.
 * @spec openspec/changes/attendance-timetable-calendar-feed/specs/timetable-calendar-feed/spec.md#requirement-calendar-subscription-feed
 */
export function calendarFeedCardProps(role) {
	const url = '/apps/learniq/api/timetable/feed'
	const learner = role === 'learner'
	return {
		statusUrl: url,
		createUrl: url,
		revokeUrl: url,
		addressPath: 'url',
		title: learner
			? 'Subscribe in your calendar'
			: 'Subscribe in your own calendar',
		extraLinks: [
			{
				path: 'webcalUrl',
				label: learner
					? 'Open in your calendar app'
					: 'Open it in your calendar app',
			},
		],
		texts: {
			intro: learner
				? 'Add this address to your calendar app to see your lessons there. Your calendar app refreshes it, so cancelled lessons and substitutes show up by themselves.'
				: 'Put this address in your calendar app to see your lessons there. Your calendar app keeps fetching it, so cancelled lessons and substitutes appear by themselves.',
			hint: learner
				? 'Anyone with this address can read your timetable. Keep it to yourself.'
				: 'Anyone who has this address can read your timetable. Keep it for yourself.',
			exists: learner
				? 'You already have a calendar address. If you lost it or shared it by mistake, reset it: the old address stops working.'
				: 'You already have a calendar address. If you lost it or shared it by mistake, make a new link: the old address then stops working.',
			addressLabel: 'Calendar address',
			createLabel: 'Make an address',
			resetLabel: 'Reset link',
			revokeLabel: 'Remove address',
			copyLabel: 'Copy address',
		},
	}
}
