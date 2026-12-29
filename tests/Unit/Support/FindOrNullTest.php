<?php

/**
 * The shared not-found reading of a find() call.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude shared lookup helper: it carries the not-found reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use JsonSerializable;
use OCA\Learniq\Support\FindOrNull;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins that a missing object reads as null, any other failure still surfaces, and a row always carries a string id.
 */
#[CoversTrait(FindOrNull::class)]
class FindOrNullTest extends TestCase {

	/**
	 * A class that exposes the trait's private helpers.
	 *
	 * @return object
	 */
	private function subject(): object {
		return new class {
			use FindOrNull;

			/**
			 * The result of a find() call, or null.
			 *
			 * @param callable $find The find() call.
			 *
			 * @return mixed
			 */
			public function one(callable $find): mixed {
				return $this->findOrNull(find: $find);
			}

			/**
			 * The serialised row of a find() call, or null.
			 *
			 * @param callable $find The find() call.
			 *
			 * @return array<string, mixed>|null
			 */
			public function row(callable $find): ?array {
				return $this->findRowOrNull(find: $find);
			}

			/**
			 * The serialised row with its id, or null.
			 *
			 * @param callable $find The find() call.
			 * @param string   $id   The id asked for.
			 *
			 * @return array<string, mixed>|null
			 */
			public function rowWithId(callable $find, string $id): ?array {
				return $this->findRowWithIdOrNull(find: $find, id: $id);
			}
		};
	}//end subject()

	/**
	 * A row object that serialises to the given value.
	 *
	 * @param mixed $value What jsonSerialize returns.
	 *
	 * @return JsonSerializable
	 */
	private function row(mixed $value): JsonSerializable {
		return new class ($value) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param mixed $value The serialised form.
			 */
			public function __construct(private readonly mixed $value) {
			}

			/**
			 * The serialised form.
			 *
			 * @return mixed
			 */
			public function jsonSerialize(): mixed {
				return $this->value;
			}
		};
	}//end row()

	/**
	 * The find() result is returned as is, and a missing object reads as null.
	 *
	 * @return void
	 */
	public function testFindOrNullReturnsTheResultOrNullWhenMissing(): void {
		$this->assertSame(expected: 'found', actual: $this->subject()->one(find: static fn (): string => 'found'));
		$this->assertNull(
			actual: $this->subject()->one(find: static function (): never {
				throw new DoesNotExistException('gone');
			})
		);
	}//end testFindOrNullReturnsTheResultOrNullWhenMissing()

	/**
	 * Only a missing object reads as null: another failure still reaches the caller.
	 *
	 * @return void
	 */
	public function testOtherFailuresStillSurface(): void {
		$this->expectException(RuntimeException::class);

		$this->subject()->one(find: static function (): never {
			throw new RuntimeException('database down');
		});
	}//end testOtherFailuresStillSurface()

	/**
	 * A row is the serialised object, and null when the object is missing or does not serialise to an array.
	 *
	 * @return void
	 */
	public function testRowIsTheSerialisedObjectOrNull(): void {
		$subject = $this->subject();

		$this->assertSame(expected: ['a' => 1], actual: $subject->row(find: fn (): JsonSerializable => $this->row(['a' => 1])));
		$this->assertNull(actual: $subject->row(find: fn (): JsonSerializable => $this->row('text')));
		$this->assertNull(actual: $subject->row(find: static fn (): ?JsonSerializable => null));
		$this->assertNull(
			actual: $subject->row(find: static function (): never {
				throw new DoesNotExistException('gone');
			})
		);
	}//end testRowIsTheSerialisedObjectOrNull()

	/**
	 * The id is the row's own, else its `@self` id, else the id asked for, always as a string.
	 *
	 * @return void
	 */
	public function testRowWithIdPrefersTheRowsOwnThenSelfThenTheAskedId(): void {
		$subject = $this->subject();

		$own  = $subject->rowWithId(find: fn (): JsonSerializable => $this->row(['id' => 5, '@self' => ['id' => 'self']]), id: 'asked');
		$self = $subject->rowWithId(find: fn (): JsonSerializable => $this->row(['@self' => ['id' => 'self'], 'x' => 1]), id: 'asked');
		$none = $subject->rowWithId(find: fn (): JsonSerializable => $this->row(['x' => 1]), id: 'asked');

		$this->assertSame(expected: '5', actual: $own['id']);
		$this->assertSame(expected: 'self', actual: $self['id']);
		$this->assertSame(expected: 1, actual: $self['x']);
		$this->assertSame(expected: 'asked', actual: $none['id']);
	}//end testRowWithIdPrefersTheRowsOwnThenSelfThenTheAskedId()

	/**
	 * A missing object has no row, so there is no id to set.
	 *
	 * @return void
	 */
	public function testRowWithIdIsNullWhenTheObjectIsMissing(): void {
		$this->assertNull(actual: $this->subject()->rowWithId(find: static fn (): ?JsonSerializable => null, id: 'asked'));
	}//end testRowWithIdIsNullWhenTheObjectIsMissing()
}//end class
