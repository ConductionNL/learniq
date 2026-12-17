<?php

/**
 * Learniq Flow Subject
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the object an OpenRegister flow item is about, for learniq's flow nodes.
 *
 * @category Flow
 * @package  OCA\Learniq\Flow
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Flow;

use OCP\IUser;
use OCP\IUserSession;
use RuntimeException;

/**
 * The record and id of a flow item, and the person the run acts for.
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */
final class FlowSubject {

	/**
	 * The record an item carries: its `json`, or the item itself.
	 *
	 * @param mixed $item A flow item.
	 *
	 * @return array<string, mixed>
	 */
	public static function record(mixed $item): array {
		if (is_array($item) === false) {
			return [];
		}

		if (is_array($item['json'] ?? null) === true) {
			return $item['json'];
		}

		return $item;
	}//end record()

	/**
	 * The object id of a record: `@self.id`, else `id` or `uuid`.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return string The id, '' when it has none.
	 */
	public static function objectId(array $record): string {
		$self = ($record['@self'] ?? null);
		if (is_array($self) === true && is_scalar($self['id'] ?? null) === true && (string)$self['id'] !== '') {
			return (string)$self['id'];
		}

		foreach (['id', 'uuid'] as $key) {
			if (is_scalar($record[$key] ?? null) === true && (string)$record[$key] !== '') {
				return (string)$record[$key];
			}
		}

		return '';
	}//end objectId()

	/**
	 * The person the run acts for. An action's steps run in the person's request.
	 *
	 * @param IUserSession $session The session.
	 *
	 * @return IUser
	 *
	 * @throws RuntimeException When the run acts for nobody.
	 */
	public static function actor(IUserSession $session): IUser {
		$user = $session->getUser();
		if ($user === null) {
			throw new RuntimeException('This step runs for a signed-in person only.');
		}

		return $user;
	}//end actor()
}//end class
