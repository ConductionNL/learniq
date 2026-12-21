<?php

/**
 * Learniq public credential read
 *
 * Reads one credential by uuid for the public verification route.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-anyone-checks-a-certificate-from-its-link-without-logging-in
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Reads one credential for a caller who is not signed in.
 *
 * The verification route is public by design: anyone holding a
 * certificate's link may check it. A visitor has no session, so a read
 * under OpenRegister's RBAC and multitenancy found nothing and every
 * certificate answered "not found" to everyone but staff. This one read
 * by uuid therefore runs without them, as the public hall screen reads
 * its screen (DisplayScreenService::screenForToken()). What leaves the
 * endpoint stays the verdict and, for a valid or expired certificate,
 * its title and holder name only (CredentialVerifyController::verdictFor());
 * the id is an unguessable uuid and the endpoint keeps its rate limit and
 * guess throttle.
 *
 * @spec openspec/specs/certification/spec.md#requirement-anyone-checks-a-certificate-from-its-link-without-logging-in
 */
final class PublicCredentialRead {

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object-read service.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * The credential's data, or null when there is none.
	 *
	 * ABSENCE COMES IN TWO SHAPES, NOT ONE. `find()` documents
	 * `@throws Exception If the object is not found`, and resolving the
	 * `learniq` register / `credential` schema slug goes through
	 * RegisterMapper::find() / SchemaMapper::find(), which raise
	 * DoesNotExistException when the register is not installed. Both shapes
	 * (and an ambiguous id) answer null here, so the caller counts them as a
	 * guess. Any other failure is a server fault and is thrown on.
	 *
	 * @param string $id Credential UUID.
	 *
	 * @return array<string, mixed>|null The credential data, or null.
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-anyone-checks-a-certificate-from-its-link-without-logging-in
	 */
	public function dataOrNull(string $id): ?array {
		try {
			$credential = $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: 'learniq', schema: 'credential'),
				_rbac: false,
				_multitenancy: false
			);
		} catch (DoesNotExistException | MultipleObjectsReturnedException) {
			return null;
		}

		if ($credential === null) {
			return null;
		}

		return $credential->jsonSerialize();
	}//end dataOrNull()
}//end class
