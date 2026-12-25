<?php

/**
 * Learniq Certificate PDF File
 *
 * Reads the PDF filinq rendered for a certificate. filinq's render endpoint
 * answers `documentRef`, the Nextcloud file id of the stored document; this
 * reads that file and nothing else: a reference that is not a file id, a
 * folder, or a file that is not a PDF reads as null.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#requirement-only-the-holder-and-the-certificates-managers-download-the-pdf
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\CertificatePdfFileInterface;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a rendered certificate PDF by its document reference.
 *
 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#requirement-only-the-holder-and-the-certificates-managers-download-the-pdf
 */
class CertificatePdfFile implements CertificatePdfFileInterface {

	/**
	 * The media type a certificate PDF has.
	 */
	public const MIME = 'application/pdf';

	/**
	 * The app that renders the PDF and its config key naming the account whose files hold it.
	 */
	private const FILINQ_APP = 'filinq';
	private const STORAGE_USER_KEY = 'report_render_storage_user';

	/**
	 * Constructor.
	 *
	 * @param IRootFolder     $rootFolder The Nextcloud file tree.
	 * @param LoggerInterface $logger     Logs a reference that could not be read.
	 * @param IAppConfig      $appConfig  Reads filinq's storage user.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The PDF the reference names, or null.
	 *
	 * @param string $documentRef The document reference filinq answered.
	 *
	 * @return string|null The PDF bytes.
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#requirement-only-the-holder-and-the-certificates-managers-download-the-pdf
	 */
	#[\Override]
	public function read(string $documentRef): ?string {
		$documentRef = trim($documentRef);
		if (preg_match('/^[1-9]\d*$/', $documentRef) !== 1) {
			return null;
		}

		try {
			$node = $this->node(fileId: (int)$documentRef);
			if ($node instanceof File === false || $node->getMimetype() !== self::MIME) {
				return null;
			}

			return $node->getContent();
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[CertificatePdfFile] Certificate PDF {ref} could not be read: {msg}',
				['ref' => $documentRef, 'msg' => $exception->getMessage()]
			);
			return null;
		}
	}//end read()

	/**
	 * The node a file id names. filinq stores the PDF in the Files of its
	 * `report_render_storage_user`, which is not mounted for the holder who
	 * downloads it, so that account's folder is searched first (as
	 * ReportCardPdfAttacher does); the whole tree is the fallback.
	 *
	 * @param int $fileId The Files file id.
	 *
	 * @return Node|null
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/tasks.md#task-5.1
	 */
	private function node(int $fileId): ?Node {
		$storageUser = $this->appConfig->getValueString(self::FILINQ_APP, self::STORAGE_USER_KEY, '');
		if ($storageUser !== '') {
			$node = $this->rootFolder->getUserFolder($storageUser)->getFirstNodeById($fileId);
			if ($node !== null) {
				return $node;
			}
		}

		return $this->rootFolder->getFirstNodeById($fileId);
	}//end node()
}//end class
