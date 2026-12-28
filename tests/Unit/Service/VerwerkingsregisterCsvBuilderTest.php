<?php

/**
 * VerwerkingsregisterCsvBuilder: OpenRegister's AVG processing log as the audit
 * pack's Art. 30 CSV, and the loud warning when the platform cannot supply it.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CsvCellSanitizer;
use OCA\Learniq\Service\VerwerkingsregisterCsvBuilder;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The passthrough CSV, the session forwarding, and each warning path.
 */
#[CoversClass(\OCA\Learniq\Service\VerwerkingsregisterCsvBuilder::class)]
#[UsesClass(\OCA\Learniq\Service\CsvCellSanitizer::class)]
class VerwerkingsregisterCsvBuilderTest extends TestCase {

	/**
	 * The [url, options] of every GET the client made.
	 *
	 * @var list<array{0: string, 1: array<string,mixed>}>
	 */
	private array $gets = [];

	/**
	 * A builder whose OpenRegister answers with the given body, or throws.
	 *
	 * @param string|null     $body       The response body, or null when not reached.
	 * @param \Throwable|null $clientFail Thrown by the GET.
	 * @param bool            $routeKnown Whether the processing-log route is registered.
	 *
	 * @return VerwerkingsregisterCsvBuilder
	 */
	private function builder(?string $body, ?\Throwable $clientFail=null, bool $routeKnown=true): VerwerkingsregisterCsvBuilder {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturnMap([['Cookie', 'nc_session=abc'], ['requesttoken', 'tok-1']]);

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		if ($routeKnown === true) {
			$urls->method('linkToRoute')->with('openregister.processingLog.index')->willReturn('/apps/openregister/api/avg/verwerkingen');
		} else {
			$urls->method('linkToRoute')->willThrowException(new RuntimeException('no route'));
		}

		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://nc.test' . $url);

		$client = $this->createMock(originalClassName: IClient::class);
		$client->method('get')->willReturnCallback(
			function (string $uri, array $options = []) use ($body, $clientFail): IResponse {
				$this->gets[] = [$uri, $options];
				if ($clientFail !== null) {
					throw $clientFail;
				}

				$response = $this->createMock(originalClassName: IResponse::class);
				$response->method('getBody')->willReturn((string)$body);
				return $response;
			}
		);

		$clients = $this->createMock(originalClassName: IClientService::class);
		$clients->method('newClient')->willReturn($client);

		return new VerwerkingsregisterCsvBuilder(
			request: $request,
			clientService: $clients,
			urlGenerator: $urls,
			sanitizer: new CsvCellSanitizer()
		);
	}//end builder()

	/**
	 * Parse CSV text into rows.
	 *
	 * @param string $csv The CSV.
	 *
	 * @return list<list<string|null>>
	 */
	private static function rows(string $csv): array {
		$lines = preg_split('/\R(?=(?:[^"]*"[^"]*")*[^"]*$)/', rtrim($csv, "\n"));
		return array_map(static fn (string $line): array => str_getcsv($line, ',', '"', ''), $lines);
	}//end rows()

	/**
	 * The platform rows pass through: header from the first row's keys, nested
	 * values as JSON, missing cells empty, formula cells neutralised; the
	 * caller's session and the window are forwarded.
	 *
	 * @return void
	 */
	public function testEntriesPassThroughAsCsv(): void {
		$body = json_encode(
			[
				'results' => [
					['activity' => 'Inschrijving', 'schema' => 'enrolment', 'actor' => 'admin', 'meta' => ['a' => 'é/x']],
					['activity' => '=HYPERLINK("x")', 'schema' => 'grade'],
				],
			]
		);

		$csv = $this->builder(body: $body)->build(dateFrom: '2026-01-01T00:00:00+01:00', dateTo: '2026-12-31');

		self::assertSame(
			expected: [
				['activity', 'schema', 'actor', 'meta'],
				['Inschrijving', 'enrolment', 'admin', '{"a":"é/x"}'],
				["\t=HYPERLINK(\"x\")", 'grade', '', ''],
			],
			actual: self::rows(csv: $csv)
		);

		self::assertCount(expectedCount: 1, haystack: $this->gets);
		self::assertSame(
			expected: 'https://nc.test/apps/openregister/api/avg/verwerkingen?register=learniq&from=2026-01-01T00%3A00%3A00%2B01%3A00&to=2026-12-31',
			actual: $this->gets[0][0]
		);
		self::assertSame(
			expected: [
				'headers' => [
					'Accept' => 'application/json',
					'Cookie' => 'nc_session=abc',
					'OCS-APIRequest' => 'true',
					'requesttoken' => 'tok-1',
				],
				'nextcloud' => ['allow_local_address' => true],
			],
			actual: $this->gets[0][1]
		);
	}//end testEntriesPassThroughAsCsv()

	/**
	 * No entries is the fixed header only.
	 *
	 * @return void
	 */
	public function testNoEntriesIsTheFixedHeader(): void {
		$csv = $this->builder(body: '{"results":[]}')->build(dateFrom: '2026-01-01', dateTo: '2026-12-31');

		self::assertSame(expected: "activity,register,schema,action,actor,subjectIdType,created\n", actual: $csv);
	}//end testNoEntriesIsTheFixedHeader()

	/**
	 * A missing route is the loud capability warning, and no request is made.
	 *
	 * @return void
	 */
	public function testAMissingRouteIsAWarning(): void {
		$csv = $this->builder(body: null, routeKnown: false)->build(dateFrom: '2026-01-01', dateTo: '2026-12-31');

		$rows = self::rows(csv: $csv);
		self::assertSame(expected: ['status', 'message'], actual: $rows[0]);
		self::assertSame(expected: 'PLATFORM CAPABILITY MISSING', actual: $rows[1][0]);
		self::assertStringContainsString(needle: 'route openregister.processingLog.index is not registered', haystack: $rows[1][1]);
		self::assertCount(expectedCount: 2, haystack: $rows);
		self::assertSame(expected: [], actual: $this->gets);
	}//end testAMissingRouteIsAWarning()

	/**
	 * An unreachable endpoint is a warning naming the failure.
	 *
	 * @return void
	 */
	public function testAnUnreachableEndpointIsAWarning(): void {
		$csv = $this->builder(body: null, clientFail: new RuntimeException('connection refused'))->build(dateFrom: 'a', dateTo: 'b');

		$rows = self::rows(csv: $csv);
		self::assertSame(expected: 'PLATFORM CAPABILITY MISSING', actual: $rows[1][0]);
		self::assertStringStartsWith(
			prefix: 'The OpenRegister AVG processing-log endpoint could not be reached (connection refused).',
			string: $rows[1][1]
		);
	}//end testAnUnreachableEndpointIsAWarning()

	/**
	 * A body that is not JSON, or JSON without results, is a warning.
	 *
	 * @return void
	 */
	public function testAnUnexpectedBodyIsAWarning(): void {
		foreach (['<html>login</html>', '{"error":"forbidden"}', '"results"'] as $body) {
			$this->gets = [];
			$rows = self::rows(csv: $this->builder(body: $body)->build(dateFrom: 'a', dateTo: 'b'));

			self::assertSame(expected: 'PLATFORM CAPABILITY MISSING', actual: $rows[1][0], message: $body);
			self::assertStringStartsWith(
				prefix: 'OpenRegister returned an unexpected response for the AVG processing log',
				string: $rows[1][1],
				message: $body
			);
		}
	}//end testAnUnexpectedBodyIsAWarning()

	/**
	 * Run a build while no php:// stream can be opened, so the in-memory
	 * buffer the CSV is written to is unavailable.
	 *
	 * @param VerwerkingsregisterCsvBuilder $builder The builder.
	 *
	 * @return string
	 */
	private static function buildWithoutMemoryStream(VerwerkingsregisterCsvBuilder $builder): string {
		$refusingWrapper = new class {

			/**
			 * The context PHP sets on a stream wrapper.
			 *
			 * @var resource|null
			 */
			public $context;

			/**
			 * Refuse to open any stream.
			 *
			 * @return bool
			 */
			public function stream_open(): bool {
				return false;
			}//end stream_open()
		};

		stream_wrapper_unregister('php');
		stream_wrapper_register('php', $refusingWrapper::class);
		set_error_handler(static fn (): bool => true);
		try {
			return $builder->build(dateFrom: '2026-01-01', dateTo: '2026-12-31');
		} finally {
			restore_error_handler();
			stream_wrapper_restore('php');
		}
	}//end buildWithoutMemoryStream()

	/**
	 * Without an in-memory buffer the entries give no CSV, and a warning is
	 * still loud as a single plain line.
	 *
	 * @return void
	 */
	public function testWithoutAMemoryBufferTheWarningIsAPlainLine(): void {
		$entries = $this->builder(body: '{"results":[{"activity":"Inschrijving"}]}');
		self::assertSame(expected: '', actual: self::buildWithoutMemoryStream(builder: $entries));

		$warning = $this->builder(body: '{"error":"forbidden"}');
		self::assertSame(
			expected: 'WARNING,OpenRegister returned an unexpected response for the AVG processing log; '
				. "the Art. 30 verwerkingsregister could not be included.\n",
			actual: self::buildWithoutMemoryStream(builder: $warning)
		);
	}//end testWithoutAMemoryBufferTheWarningIsAPlainLine()
}//end class
