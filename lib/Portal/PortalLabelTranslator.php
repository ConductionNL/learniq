<?php

/**
 * Learniq portal label translator
 *
 * Puts the visible words of a portal manifest into the reader's language.
 * Portaliq shows a contribution's `label`, `submitLabel` and `successMessage`
 * strings exactly as the app sends them: its normaliser keeps a column label
 * only when it is a plain string, so a per-language map would be dropped.
 * The app therefore answers in the reader's language itself, through its own
 * catalogue (l10n/<lang>.json). Nextcloud picks that language per request
 * from the browser's Accept-Language when the portal visitor has no account,
 * so a guardian on a Dutch browser reads "Mijn kinderen" instead of
 * "My children".
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

use OCP\IL10N;

/**
 * Translates the visible strings of a portal manifest, and nothing else.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class PortalLabelTranslator {

	/**
	 * The manifest keys whose string value a reader sees.
	 *
	 * Identifiers, field names, schema slugs and `labelField` (a field NAME)
	 * are never translated: portaliq matches on them.
	 *
	 * @var array<int, string>
	 */
	private const VISIBLE_KEYS = [
		'label',
		'submitLabel',
		// The button once a time is chosen, its `{choice}` place filled by portaliq.
		'choiceSubmitLabel',
		'successMessage',
		'unit',
		'fallback',
		'group',
		'otherLabel',
		'requiredMessage',
		'buttonLabel',
		'template',
		'eyebrow',
		'soonLabel',
		'noteLabel',
		// A form field's hint under its label (employer-portal-audience).
		'help',
		// A timetable's label over the first lesson (portaliq calendar-timetable-display).
		'firstLabel',
		// The heading and help text of the messages form (portal-message-contacts).
		'composeLabel',
		'composeHint',
		// A task's title sentence; its `{field}` places stay as they are (portaliq lookup-by-row-field).
		'titleTemplate',
		// A link or QR column's words for its link (portaliq link-field-qr-code).
		'linkLabel',
		// A documents block's line beside its heading, its words when empty and a page's
		// opening text (portaliq documents-for-each-record, guardian-reports-and-documents).
		'subtitle',
		'emptyLabel',
		// A cta's label when the field its label names is empty (portaliq cta
		// `labelWhenEmpty`; wilgenboom/Detail "Bericht sturen").
		'labelWhenEmpty',
		// A row action's words on one dated row; its `{field:day}` places stay (portaliq rowLabel).
		'rowLabel',
		'markdown',
		// A form's save-for-later button (portaliq action-draft-label).
		'draftLabel',
	];

	/**
	 * Keys a reader sees only inside a calendar source (portal-parent-child-record):
	 * elsewhere `kind` is a machine value (`inbox`, `timedTask`).
	 *
	 * @var array<int, string>
	 */
	private const SOURCE_KEYS = ['kind', 'title'];

	/**
	 * The manifest key whose map VALUES a reader sees: how a stored value
	 * reads (portaliq contribution-value-labels). Its keys are stored values
	 * and never move.
	 *
	 * @var string
	 */
	private const VALUE_LABELS_KEY = 'valueLabels';

	/**
	 * Keys whose value may be a word in two forms, `{one, other}`, both of
	 * which a reader sees: a figure card's unit and a detail's label
	 * (portaliq kpi-unit-singular-and-plural).
	 *
	 * @var array<int, string>
	 */
	private const COUNTED_KEYS = ['unit', 'label'];

	/**
	 * Keys whose value is a rule the site reads, never words: the values of
	 * a range question's open end (portaliq REQ-SDR-001) are answers to
	 * compare, so a translation would break the rule.
	 *
	 * @var array<int, string>
	 */
	private const RULE_KEYS = ['openEndWhen'];

	/**
	 * The keys whose children are read in a context named after the key.
	 */
	private const NESTED_CONTEXTS = ['sources', 'values', 'phrases', 'confirmation', 'steps', 'lookups', 'followUp'];

	/**
	 * Maps from a field to the words a reader sees, whose every value is
	 * visible: a template block's words for an empty field (portaliq REQ-SMO-027)
	 * and a rows block's words for each status value (portaliq
	 * a-row-may-carry-a-line-above-its-title).
	 */
	private const WORDS_BY_FIELD_KEYS = ['whenEmpty', 'statusLabels'];

	/**
	 * The two forms of a counted word.
	 *
	 * @var array<int, string>
	 */
	private const COUNTED_FORMS = ['one', 'other'];

	/**
	 * The only keys a reader sees in a context that names its own: a counted
	 * word's two forms, a confirmation's sentences and a form step's title
	 * and description (placement-steps-and-assessment-draft).
	 *
	 * @var array<string, array<int, string>>
	 */
	private const VISIBLE_KEYS_BY_CONTEXT = [
		'counted'      => self::COUNTED_FORMS,
		'confirmation' => ['title', 'body', 'next'],
		'step'         => ['title', 'description'],
		// A create's second button and the sentence under both (portaliq create-action-follow-up).
		'followUp'     => ['skipLabel', 'note'],
	];

	/**
	 * The context the items of a list, or the maps of a summary's phrases,
	 * are read in, by the context of their parent.
	 *
	 * @var array<string, string>
	 */
	private const CONTEXT_BY_PARENT = ['phrases' => 'values', 'sources' => 'source', 'steps' => 'step', 'lookups' => 'lookup'];

	/**
	 * Constructor.
	 *
	 * @param IL10N|null $l10n Learniq's catalogue in the reader's language, or null to keep the English source.
	 */
	public function __construct(
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * The manifest with every visible string in the reader's language.
	 *
	 * @param array<array-key, mixed> $manifest The manifest, in English.
	 * @param string $context Where the manifest sits: '' at the top, `sources`, `source`, `values` or `counted` below.
	 *
	 * @return array<array-key, mixed> The same manifest, its visible strings translated.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function translate(array $manifest, string $context=''): array {
		if ($this->l10n === null) {
			return $manifest;
		}

		foreach ($manifest as $key => $value) {
			if (self::isStoredFallback(key: $key, context: $context, manifest: $manifest) === true) {
				continue;
			}

			$manifest[$key] = $this->translateEntry(entry: new ManifestEntry(key: $key, value: $value), context: $context);
		}

		return $manifest;
		}//end translate()

	/**
	 * Whether a key is a lookup's `fallback` that stands in for a stored
	 * value: a lookup without `values` writes the value it finds as it is,
	 * and its fallback in that value's place, so a rows block's
	 * `statusLabels` and `statusTones` can key on it (portaliq
	 * a-row-may-carry-a-line-above-its-title). With `values` the fallback is
	 * words a reader sees, as before.
	 *
	 * @param int|string              $key      The key.
	 * @param string                  $context  Where the key sits.
	 * @param array<array-key, mixed> $manifest The array the key sits in.
	 *
	 * @return bool
	 */
	private static function isStoredFallback(int|string $key, string $context, array $manifest): bool {
		return $key === 'fallback' && $context === 'lookup' && array_key_exists('values', $manifest) === false;
	}//end isStoredFallback()

	/**
	 * One manifest value in the reader's language: a nested array walked in
	 * its own context, a visible string translated, anything else as it is.
	 *
	 * @param ManifestEntry $entry   The key and its value.
	 * @param string        $context Where the key sits.
	 *
	 * @return mixed The value, translated where a reader sees it; a rule as it is.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-says-when-in-one-question
	 */
	private function translateEntry(ManifestEntry $entry, string $context): mixed {
		if (in_array($entry->key, self::RULE_KEYS, true) === true) {
			return $entry->value;
		}

		if (is_array($entry->value) === true) {
			return $this->translateNested(entry: $entry, context: $context);
		}

		if (is_string($entry->value) === true && $this->isVisible(key: $entry->key, context: $context) === true) {
			return $this->l10n?->t($entry->value);
		}

		return $entry->value;
	}//end translateEntry()

	/**
	 * A nested array in the reader's language: a `valueLabels` map by its
	 * labels, any other array walked in the context its key gives it.
	 *
	 * @param ManifestEntry $entry   The key and its array value.
	 * @param string        $context Where the key sits.
	 *
	 * @return array<array-key, mixed> The array, translated.
	 */
	private function translateNested(ManifestEntry $entry, string $context): array {
		if ($entry->key === self::VALUE_LABELS_KEY) {
			return $this->translateValueLabels(labels: $entry->value);
		}

		return $this->translate(manifest: $entry->value, context: $this->contextOf(key: $entry->key, context: $context));
	}//end translateNested()

	/**
	 * The context the children of a key are read in: `sources` items are
	 * calendar sources, `values` holds a lookup's labels by value, and a
	 * `unit` or `label` map holds a counted word's singular and plural.
	 *
	 * @param int|string $key The key of the nested array.
	 * @param string $context The context of its parent.
	 *
	 * @return string
	 */
	private function contextOf(int|string $key, string $context): string {
		$byKey = $this->contextByKey(key: $key);
		if ($byKey !== null) {
			return $byKey;
		}

		$byParent = $this->contextByParent(key: $key, context: $context);
		if ($byParent !== null) {
			return $byParent;
		}

		if (is_string($key) === true && in_array($key, self::COUNTED_KEYS, true) === true) {
			return 'counted';
		}

		return '';
		}//end contextOf()

	/**
	 * The context a key names by itself: a nested context, or the visible
	 * words of a map from a field.
	 *
	 * @param int|string $key The key of the nested array.
	 *
	 * @return string|null The context, or null when the key alone does not decide it.
	 */
	private function contextByKey(int|string $key): ?string {
		if (in_array($key, self::NESTED_CONTEXTS, true) === true) {
			return (string)$key;
		}

		if (in_array($key, self::WORDS_BY_FIELD_KEYS, true) === true) {
			return 'values';
		}

		return null;
	}//end contextByKey()

	/**
	 * The context its parent gives a nested array: a summary's phrases are
	 * maps of answer to words, one per field; a calendar's sources and a
	 * form's steps are lists of sources and steps.
	 *
	 * @param int|string $key     The key of the nested array.
	 * @param string     $context The context of its parent.
	 *
	 * @return string|null The context, or null when the parent gives none.
	 */
	private function contextByParent(int|string $key, string $context): ?string {
		if (isset(self::CONTEXT_BY_PARENT[$context]) === false) {
			return null;
		}

		if ($context === 'phrases' || is_int($key) === true) {
			return self::CONTEXT_BY_PARENT[$context];
		}

		return null;
	}//end contextByParent()

	/**
	 * Whether a string value under this key is one a reader sees.
	 *
	 * @param int|string $key The key.
	 * @param string $context Where the key sits.
	 *
	 * @return bool
	 */
	private function isVisible(int|string $key, string $context): bool {
		if ($context === 'values') {
			return true;
		}

		if (isset(self::VISIBLE_KEYS_BY_CONTEXT[$context]) === true) {
			return in_array($key, self::VISIBLE_KEYS_BY_CONTEXT[$context], true) === true;
		}

		if (is_string($key) === false) {
			return false;
		}

		return $this->isVisibleKey(key: $key, context: $context);
		}//end isVisible()

	/**
	 * Whether a named key outside the special contexts is one a reader sees.
	 *
	 * @param string $key     The key.
	 * @param string $context Where the key sits: '' or `source`.
	 *
	 * @return bool
	 */
	private function isVisibleKey(string $key, string $context): bool {
		return in_array($key, self::VISIBLE_KEYS, true) === true
			|| ($context === 'source' && in_array($key, self::SOURCE_KEYS, true) === true);
	}//end isVisibleKey()

	/**
	 * A `valueLabels` map with every string label in the reader's language;
	 * the stored values it is keyed by stay as they are.
	 *
	 * @param array<array-key, mixed> $labels The map, in English.
	 *
	 * @return array<array-key, mixed> The same map, its labels translated.
	 *
	 * @spec openspec/changes/parent-portal-value-labels/specs/portal-contribution/spec.md
	 */
	private function translateValueLabels(array $labels): array {
		foreach ($labels as $value => $label) {
			if (is_string($label) === true && $this->l10n !== null) {
				$labels[$value] = $this->l10n->t($label);
			}
		}

		return $labels;
	}//end translateValueLabels()
}//end class
