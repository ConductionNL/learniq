<?php

/**
 * Learniq AI Feature Note Controller
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Saves the school's explanation of one AI feature on the AI processing
 * disclosure page. The explanations live as one map, keyed by feature slug, on
 * the school's `ai-disclosure-text` object, so a row of the page cannot save
 * its own note through the generic object endpoint without overwriting the
 * others: this endpoint merges one entry into that map. The save keeps the
 * caller's OpenRegister RBAC, so the schema's authorisation still decides.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md#scenario-a-school-explains-one-ai-feature-from-its-row
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCA\Learniq\Support\SavesInSchema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes one feature's explanation into the school's disclosure text.
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md#scenario-a-school-explains-one-ai-feature-from-its-row
 */
class AiFeatureNoteController extends Controller {
	use SavesInSchema;

	/**
	 * OR register slug for Learniq objects.
	 *
	 * @var string
	 */
	private const LEARNIQ_REGISTER = 'learniq';

	/**
	 * Slug of the school's own disclosure text schema.
	 *
	 * @var string
	 */
	private const DISCLOSURE_TEXT_SCHEMA = 'ai-disclosure-text';

	/**
	 * The primary roles that may write an explanation, as on the disclosure page.
	 *
	 * @var list<string>
	 */
	private const EDITOR_ROLES = ['compliance-officer', 'admin'];

	/**
	 * The longest explanation the schema stores.
	 *
	 * @var int
	 */
	private const MAX_NOTE_LENGTH = 5000;

	/**
	 * A feature slug as Hermiq's register names it.
	 *
	 * @var string
	 */
	private const SLUG_PATTERN = '/^[a-z0-9][a-z0-9._-]{0,127}$/';

	/**
	 * Constructor.
	 *
	 * @param IRequest                      $request       HTTP request.
	 * @param IUserSession                  $userSession   Current user session.
	 * @param ObjectService                 $objectService OR object service for the text read and save.
	 * @param DashboardRoleServiceInterface $roles         The caller's primary role.
	 * @param LoggerInterface               $logger        PSR logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ObjectService $objectService,
		private readonly DashboardRoleServiceInterface $roles,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Save the school's explanation of one AI feature. An empty note removes it.
	 *
	 * @param string      $slug The feature's slug in Hermiq's agentaifeature register.
	 * @param string|null $note The explanation; empty or null removes it.
	 *
	 * @return JSONResponse `{slug, note}` on success, `{error}` otherwise.
	 *
	 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md#scenario-a-school-explains-one-ai-feature-from-its-row
	 */
	#[NoAdminRequired]
	public function update(string $slug, ?string $note=null): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		if (in_array($this->roles->resolvePrimaryRole($user), self::EDITOR_ROLES, true) === false) {
			return new JSONResponse(
				data: ['error' => 'Only a compliance officer or an administrator can explain an AI feature.'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		$note = trim((string) $note);
		if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
			return new JSONResponse(data: ['error' => 'This is not the name of an AI feature.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if (mb_strlen($note) > self::MAX_NOTE_LENGTH) {
			return new JSONResponse(data: ['error' => 'An explanation can be at most 5000 characters long.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		try {
			$this->saveNote(slug: $slug, note: $note);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[AiFeatureNoteController] Saving the explanation of {slug} failed: {message}',
				['slug' => $slug, 'message' => $e->getMessage()]
			);
			return new JSONResponse(data: ['error' => 'The explanation could not be saved. Try again.'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$saved = null;
		if ($note !== '') {
			$saved = $note;
		}

		return new JSONResponse(data: ['slug' => $slug, 'note' => $saved]);
	}//end update()

	/**
	 * Merge one explanation into the school's text, creating the text when it does not exist yet.
	 *
	 * @param string $slug The feature slug.
	 * @param string $note The explanation, or '' to remove it.
	 *
	 * @return void
	 */
	private function saveNote(string $slug, string $note): void {
		$existing = $this->objectService->findAll(
			['filters' => ['register' => self::LEARNIQ_REGISTER, 'schema' => self::DISCLOSURE_TEXT_SCHEMA], 'limit' => 1]
		);
		$text     = self::asArray(row: $existing[0] ?? null) ?? [];
		$uuid     = (string) ($text['id'] ?? ($text['uuid'] ?? ''));

		$notes = [];
		if (is_array($text['featureNotes'] ?? null) === true) {
			$notes = $text['featureNotes'];
		}

		unset($notes[$slug]);
		if ($note !== '') {
			$notes[$slug] = $note;
		}

		if ($uuid === '') {
			$this->saveInSchema(object: ['featureNotes' => $notes], register: self::LEARNIQ_REGISTER, schema: self::DISCLOSURE_TEXT_SCHEMA);
			return;
		}

		$object = array_merge($text, ['featureNotes' => $notes]);
		unset($object['@self'], $object['id']);
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: self::DISCLOSURE_TEXT_SCHEMA), uuid: $uuid)
		);
	}//end saveNote()

	/**
	 * A row as an array: an array as it is, an object through jsonSerialize(), anything else null.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function asArray(mixed $row): ?array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$serialized = $row->jsonSerialize();
			if (is_array($serialized) === true) {
				return $serialized;
			}
		}

		return null;
	}//end asArray()
}//end class
