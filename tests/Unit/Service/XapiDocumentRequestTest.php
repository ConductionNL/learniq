<?php

/**
 * Tests for the xAPI document request parser.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-management/spec.md#requirement-run-cmi5--xapi-natively-with-scorm-shim
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Exception\XapiRequestException;
use OCA\Learniq\Service\XapiDocumentRequest;
use OCA\Learniq\Service\XapiDocumentStore;
use OCA\Learniq\Service\XapiRequestBody;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Exercises the parameter, body and precondition checks of one document request.
 */
class XapiDocumentRequestTest extends TestCase {

	/**
	 * The document store, used only to build keys.
	 *
	 * @var XapiDocumentStore&MockObject
	 */
	private XapiDocumentStore $store;

	/**
	 * The raw body reader.
	 *
	 * @var XapiRequestBody&MockObject
	 */
	private XapiRequestBody $bodyReader;

	/**
	 * The request under test.
	 *
	 * @var XapiDocumentRequest
	 */
	private XapiDocumentRequest $subject;

	/**
	 * Build the subject with a store that echoes the key parts it is given.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = $this->createMock(XapiDocumentStore::class);
		$this->store->method('key')->willReturnCallback(
			static fn (string $kind, string $actorId, string $activityId, string $registration, string $documentId): array => [
				'kind'         => $kind,
				'actorId'      => $actorId,
				'activityId'   => $activityId,
				'registration' => $registration,
				'documentId'   => $documentId,
			]
		);
		$this->bodyReader = $this->createMock(XapiRequestBody::class);
		$this->subject    = new XapiDocumentRequest(documents: $this->store, body: $this->bodyReader);
	}//end setUp()

	/**
	 * A request with a URI and headers.
	 *
	 * @param string               $query   The query string, without the question mark.
	 * @param array<string,string> $headers The request headers.
	 *
	 * @return IRequest&MockObject The request.
	 */
	private function request(string $query = '', array $headers = []): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getRequestUri')->willReturn('/index.php/apps/learniq/xapi/activities/state?' . $query);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => ($headers[$name] ?? ''));

		return $request;
	}//end request()

	/**
	 * Assert a callable throws an xAPI exception with a status.
	 *
	 * @param int      $status The expected status.
	 * @param callable $call   The call.
	 *
	 * @return void
	 */
	private function assertStatus(int $status, callable $call): void {
		try {
			$call();
		} catch (XapiRequestException $e) {
			$this->assertSame($status, $e->getStatus());

			return;
		}

		$this->fail('Expected an XapiRequestException with status ' . $status);
	}//end assertStatus()

	/**
	 * The agent parameter naming the authenticated learner is returned.
	 *
	 * @return void
	 */
	public function testAgentReturnedForTheAuthenticatedLearner(): void {
		$agent   = ['account' => ['name' => 'anna']];
		$request = $this->request(query: 'agent=' . rawurlencode((string)json_encode($agent)));

		$this->assertSame($agent, $this->subject->agent(request: $request, actorId: 'anna'));
	}//end testAgentReturnedForTheAuthenticatedLearner()

	/**
	 * A missing or non-JSON agent is a 400.
	 *
	 * @return void
	 */
	public function testAgentMissingOrNotJsonIs400(): void {
		$this->assertStatus(Http::STATUS_BAD_REQUEST, fn () => $this->subject->agent(request: $this->request(), actorId: 'anna'));
		$this->assertStatus(Http::STATUS_BAD_REQUEST, fn () => $this->subject->agent(request: $this->request(query: 'agent=nope'), actorId: 'anna'));
	}//end testAgentMissingOrNotJsonIs400()

	/**
	 * An agent naming someone else is a 403.
	 *
	 * @return void
	 */
	public function testAgentNamingSomeoneElseIs403(): void {
		$request = $this->request(query: 'agent=' . rawurlencode((string)json_encode(['account' => ['name' => 'bob']])));

		$this->assertStatus(Http::STATUS_FORBIDDEN, fn () => $this->subject->agent(request: $request, actorId: 'anna'));
	}//end testAgentNamingSomeoneElseIs403()

	/**
	 * A state key carries the activity, lowercase-agnostic registration and state id.
	 *
	 * @return void
	 */
	public function testStateKeyCarriesTheQueryParts(): void {
		$uuid    = '123e4567-e89b-12d3-a456-426614174000';
		$request = $this->request(query: 'activityId=' . rawurlencode('https://example.org/act/1') . '&registration=' . $uuid . '&stateId=s1');

		$key = $this->subject->key(request: $request, kind: XapiDocumentStore::KIND_STATE, actorId: 'anna', needsId: true);

		$this->assertSame('https://example.org/act/1', $key['activityId']);
		$this->assertSame($uuid, $key['registration']);
		$this->assertSame('s1', $key['documentId']);
		$this->assertSame('anna', $key['actorId']);
	}//end testStateKeyCarriesTheQueryParts()

	/**
	 * An agent profile key reads the profile id and leaves the state parts empty.
	 *
	 * @return void
	 */
	public function testProfileKeyUsesProfileId(): void {
		$key = $this->subject->key(request: $this->request(query: 'profileId=p1'), kind: XapiDocumentStore::KIND_AGENT_PROFILE, actorId: 'anna', needsId: true);

		$this->assertSame('p1', $key['documentId']);
		$this->assertSame('', $key['activityId']);
		$this->assertSame('', $key['registration']);
	}//end testProfileKeyUsesProfileId()

	/**
	 * A malformed activity IRI or registration is a 400.
	 *
	 * @return void
	 */
	public function testStateKeyRejectsBadActivityAndRegistration(): void {
		$kind = XapiDocumentStore::KIND_STATE;
		$this->assertStatus(Http::STATUS_BAD_REQUEST, fn () => $this->subject->key(request: $this->request(query: 'activityId=not+an+iri'), kind: $kind, actorId: 'anna', needsId: false));
		$this->assertStatus(Http::STATUS_BAD_REQUEST, fn () => $this->subject->key(request: $this->request(query: 'activityId=urn:x:1&registration=nope'), kind: $kind, actorId: 'anna', needsId: false));
	}//end testStateKeyRejectsBadActivityAndRegistration()

	/**
	 * A verb that needs a document id and gets none is a 400; a list verb does not need one.
	 *
	 * @return void
	 */
	public function testKeyRequiresDocumentIdOnlyWhenAsked(): void {
		$kind = XapiDocumentStore::KIND_AGENT_PROFILE;
		$this->assertStatus(Http::STATUS_BAD_REQUEST, fn () => $this->subject->key(request: $this->request(), kind: $kind, actorId: 'anna', needsId: true));
		$this->assertSame('', $this->subject->key(request: $this->request(), kind: $kind, actorId: 'anna', needsId: false)['documentId']);
	}//end testKeyRequiresDocumentIdOnlyWhenAsked()

	/**
	 * Since accepts a timestamp and an empty value, and refuses anything else.
	 *
	 * @return void
	 */
	public function testSinceValidatesTheTimestamp(): void {
		$this->assertSame('', $this->subject->since(request: $this->request()));
		$this->assertSame('2026-12-01T10:00:00Z', $this->subject->since(request: $this->request(query: 'since=2026-12-01T10:00:00Z')));
		$this->assertStatus(Http::STATUS_BAD_REQUEST, fn () => $this->subject->since(request: $this->request(query: 'since=yesterday-ish-nope')));
	}//end testSinceValidatesTheTimestamp()

	/**
	 * A body within the limit is returned, one over it is a 413.
	 *
	 * @return void
	 */
	public function testBodyIsLimited(): void {
		$this->bodyReader->method('read')->willReturnOnConsecutiveCalls('{"a":1}', str_repeat('x', XapiDocumentStore::MAX_BYTES + 1));

		$this->assertSame('{"a":1}', $this->subject->body());
		$this->assertStatus(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, fn () => $this->subject->body());
	}//end testBodyIsLimited()

	/**
	 * The content type defaults to octet-stream and otherwise is the trimmed header.
	 *
	 * @return void
	 */
	public function testContentTypeDefaults(): void {
		$this->assertSame('application/octet-stream', $this->subject->contentType(request: $this->request()));
		$this->assertSame('application/json', $this->subject->contentType(request: $this->request(headers: ['Content-Type' => ' application/json '])));
	}//end testContentTypeDefaults()

	/**
	 * If-Match fails with no document and with a different ETag, and passes with the same one.
	 *
	 * @return void
	 */
	public function testIfMatchPreconditions(): void {
		$this->subject->checkPreconditions(request: $this->request(headers: ['If-Match' => '"a", "b"']), current: '"b"', strictPut: false);
		$this->subject->checkPreconditions(request: $this->request(headers: ['If-Match' => '*']), current: '"b"', strictPut: false);
		$this->assertStatus(Http::STATUS_PRECONDITION_FAILED, fn () => $this->subject->checkPreconditions(request: $this->request(headers: ['If-Match' => '"a"']), current: '"b"', strictPut: false));
		$this->assertStatus(Http::STATUS_PRECONDITION_FAILED, fn () => $this->subject->checkPreconditions(request: $this->request(headers: ['If-Match' => '"a"']), current: null, strictPut: false));
	}//end testIfMatchPreconditions()

	/**
	 * If-None-Match fails when it names the current document, and passes when it is absent or differs.
	 *
	 * @return void
	 */
	public function testIfNoneMatchPreconditions(): void {
		$this->assertStatus(Http::STATUS_PRECONDITION_FAILED, fn () => $this->subject->checkPreconditions(request: $this->request(headers: ['If-None-Match' => '*']), current: '"b"', strictPut: false));
		$this->assertStatus(Http::STATUS_PRECONDITION_FAILED, fn () => $this->subject->checkPreconditions(request: $this->request(headers: ['If-None-Match' => 'b']), current: '"b"', strictPut: false));
		$this->subject->checkPreconditions(request: $this->request(headers: ['If-None-Match' => '"c"']), current: '"b"', strictPut: false);
		$this->subject->checkPreconditions(request: $this->request(headers: ['If-None-Match' => '*']), current: null, strictPut: false);
		$this->addToAssertionCount(1);
	}//end testIfNoneMatchPreconditions()

	/**
	 * A strict PUT over an existing document without either header is a 409; creating is allowed.
	 *
	 * @return void
	 */
	public function testStrictPutBlindOverwriteIs409(): void {
		$this->assertStatus(Http::STATUS_CONFLICT, fn () => $this->subject->checkPreconditions(request: $this->request(), current: '"b"', strictPut: true));
		$this->subject->checkPreconditions(request: $this->request(), current: null, strictPut: true);
		$this->subject->checkPreconditions(request: $this->request(), current: '"b"', strictPut: false);
		$this->subject->checkPreconditions(request: $this->request(headers: ['If-Match' => '"b"']), current: '"b"', strictPut: true);
		$this->addToAssertionCount(1);
	}//end testStrictPutBlindOverwriteIs409()
}//end class
