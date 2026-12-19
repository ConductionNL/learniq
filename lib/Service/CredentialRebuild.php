<?php

/**
 * Learniq credential rebuild
 *
 * Rebuilds one credential for a bulk reissue: the course it is printed from,
 * freshly signed Open Badges and Europass payloads, the history fields, the
 * wallet note and the PDF rendered again on the course's current template.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/certification/spec.md#requirement-staff-reissue-every-certificate-of-a-course-in-one-action
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\CertificatePdfDelegationServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The transition data a reissue writes for one credential.
 *
 * @spec openspec/specs/certification/spec.md#requirement-staff-reissue-every-certificate-of-a-course-in-one-action
 */
final class CredentialRebuild {

	/**
	 * The register.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The rendered-PDF fields a reissue replaces when the course names a template.
	 */
	private const PDF_FIELDS = ['pdfDocumentRef', 'pdfRenderStatus', 'pdfRenderError'];

	/**
	 * Constructor.
	 *
	 * @param ObjectService            $objects     OpenRegister object access.
	 * @param CredentialSigningService $signer      Rebuilds and signs the Open Badges payload.
	 * @param EuropassIssuer           $europass    Rebuilds and signs the Europass form.
	 * @param LoggerInterface          $logger      Logs a course that could not be read.
	 * @param CertificatePdfDelegationServiceInterface $certificatePdf Prints the reissued certificate on the course's current template, fail soft.
	 */
	public function __construct(
		private readonly ObjectService $objects,
		private readonly CredentialSigningService $signer,
		private readonly EuropassIssuer $europass,
		private readonly LoggerInterface $logger,
		private readonly CertificatePdfDelegationServiceInterface $certificatePdf,
	) {
	}//end __construct()

	/**
	 * The transition data for one credential.
	 *
	 * @param array<string, mixed> $credential The credential.
	 * @param CredentialReissueRun $run        The run.
	 * @param array<string, mixed> $course     The course, empty when it could not be read.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the credential could not be signed.
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-staff-reissue-every-certificate-of-a-course-in-one-action
	 */
	public function signedData(array $credential, CredentialReissueRun $run, array $course): array {
		$data = $this->rebuilt(credential: $credential, run: $run, course: $course);
		if ($data === null) {
			throw new RuntimeException('the credential could not be signed');
		}

		return $data;
	}//end signedData()

	/**
	 * The course whose certificates are reissued, or an empty array when it
	 * cannot be read: the reissue then goes on without a PDF render.
	 *
	 * @param string $courseId The course uuid.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-staff-reissue-every-certificate-of-a-course-in-one-action
	 */
	public function course(string $courseId): array {
		try {
			$course = $this->objects->find(
				id: $courseId,
				options: new ObjectFindOptions(register: self::REGISTER, schema: 'course'),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[CredentialReissueService] Course {id} could not be read for the PDF render: {msg}',
				['id' => $courseId, 'msg' => $exception->getMessage()]
			);
			return [];
		}

		if ($course === null) {
			return [];
		}

		return $course->jsonSerialize();
	}//end course()

	/**
	 * The transition data: freshly signed payloads and the history fields.
	 * Identity and dates are passed to the signer as they are and never
	 * written back. When the course names a certificate template, the PDF is
	 * rendered again from it and replaces the stored one.
	 *
	 * @param array<string, mixed> $credential The credential.
	 * @param CredentialReissueRun $run        The run.
	 * @param array<string, mixed> $course     The course, empty when it could not be read.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#requirement-reissuing-renders-the-pdf-again
	 */
	private function rebuilt(array $credential, CredentialReissueRun $run, array $course): ?array {
		$current = $this->currentCredential(credential: $credential);
		$signed = $this->signer->sign(credential: $current);
		if ($signed === null) {
			return null;
		}

		$signed = $this->europass->withEuropass(credential: $signed);
		$data = $this->signedFields(signed: $signed, credential: $credential);
		$data['issuedBy'] = $current['issuedBy'];
		$data['edciPayload'] = $signed['edciPayload'] ?? ($credential['edciPayload'] ?? null);
		$data += $run->historyFields(previousCount: (int)($credential['reissueCount'] ?? 0), now: date(DATE_ATOM));

		return $this->withPdf(signed: $signed, course: $course, data: $this->withWalletNote(credential: $credential, data: $data));
	}//end rebuilt()

	/**
	 * The transition data with the PDF rendered again on the course's current
	 * template. A course without `certificateTemplateSlug` leaves the stored
	 * PDF fields alone; a failed render replaces them with its status and
	 * reason, so the old document is not offered as the reissued one.
	 *
	 * @param array<string, mixed> $signed The freshly signed credential.
	 * @param array<string, mixed> $course The course.
	 * @param array<string, mixed> $data   The transition data so far.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#requirement-reissuing-renders-the-pdf-again
	 */
	private function withPdf(array $signed, array $course, array $data): array {
		if (trim((string)($course['certificateTemplateSlug'] ?? '')) === '') {
			return $data;
		}

		$rendered = $this->certificatePdf->render(credential: $signed, course: $course);
		foreach (self::PDF_FIELDS as $field) {
			$data[$field] = $rendered[$field] ?? null;
		}

		// The render keeps a document it did not make; the reissued
		// certificate must not point at the one from before the reissue.
		if ($data['pdfRenderStatus'] !== 'rendered') {
			$data['pdfDocumentRef'] = null;
		}

		return $data;
	}//end withPdf()

	/**
	 * The credential as it is signed again: the tenant's current School name
	 * as issuer (else the stored one), without the old signed payloads.
	 *
	 * @param array<string, mixed> $credential The credential.
	 *
	 * @return array<string, mixed>
	 */
	private function currentCredential(array $credential): array {
		$current = $credential;
		$current['issuedBy'] = $this->issuerName(tenantId: (string)($credential['tenant_id'] ?? '')) ?? ($credential['issuedBy'] ?? '');
		unset($current['openbadges3Payload'], $current['signature'], $current['edciPayload']);

		return $current;
	}//end currentCredential()

	/**
	 * The freshly signed fields; the verification URL falls back to the stored one.
	 *
	 * @param array<string, mixed> $signed     The signed credential.
	 * @param array<string, mixed> $credential The stored credential.
	 *
	 * @return array<string, mixed>
	 */
	private function signedFields(array $signed, array $credential): array {
		return [
			'openbadges3Payload' => $signed['openbadges3Payload'],
			'signature' => $signed['signature'],
			'issuerDid' => $signed['issuerDid'],
			'verificationUrl' => $signed['verificationUrl'] ?? ($credential['verificationUrl'] ?? null),
		];
	}//end signedFields()

	/**
	 * A wallet holding the previous version is told to fetch the new one:
	 * its offer status is cleared and a dated note added.
	 *
	 * @param array<string, mixed> $credential The stored credential.
	 * @param array<string, mixed> $data       The transition data.
	 *
	 * @return array<string, mixed>
	 */
	private function withWalletNote(array $credential, array $data): array {
		if (in_array(($credential['walletOfferStatus'] ?? null), ['offered', 'claimed'], true) === true) {
			$data['walletOfferStatus'] = null;
			$date = substr($data['reissuedAt'], 0, 10);
			$data['walletOfferNote'] = 'The wallet holds the version from before the reissue of ' . $date . '. Offer the new version again.';
		}

		return $data;
	}//end withWalletNote()

	/**
	 * The tenant's School name, the issuer on a newly issued credential, or null.
	 *
	 * @param string $tenantId The tenant.
	 *
	 * @return string|null
	 */
	private function issuerName(string $tenantId): ?string {
		$rows = $this->objects->findAll(
			config: ['filters' => ['register' => self::REGISTER, 'schema' => 'school', 'tenant_id' => $tenantId], 'limit' => 1],
			_rbac: false,
			_multitenancy: false
		);
		if ($rows === []) {
			return null;
		}

		$row = $rows[0];
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false || (string)($row['name'] ?? '') === '') {
			return null;
		}

		return (string)$row['name'];
	}//end issuerName()
}//end class
