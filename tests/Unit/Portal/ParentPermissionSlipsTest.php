<?php
/**
 * Learniq ParentPermissionSlips tests
 *
 * The guardian sees the school's open permission requests that name one of
 * her children, and answers one through learniq's own receiver.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/changes/archive/2026-11-24-permission-slips
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ParentPermissionSlips;
use OCA\Learniq\Portal\ParentPortalCollections;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the guardian's permission requests and the answer action.
 */
class ParentPermissionSlipsTest extends TestCase
{
    private ParentPermissionSlips $slips;

    /**
     * Build the class under test.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->slips = new ParentPermissionSlips();
    }//end setUp()

    /**
     * The collection holds only open requests, scoped to the guardian's children.
     *
     * @return void
     */
    public function testCollectionListsOpenRequestsThroughTheChildJoin(): void
    {
        $join = ['via' => 'learnerRefs', 'register' => 'learniq'];

        $collections = $this->slips->collections($join);

        $this->assertCount(1, $collections);
        $collection = $collections[0];
        $this->assertSame(ParentPermissionSlips::COLLECTION, $collection['id']);
        $this->assertSame('permission-request', $collection['schema']);
        $this->assertSame($join, $collection['via']);
        $this->assertSame(['lifecycle' => 'open'], $collection['filter']);
        $this->assertSame('learnerRefs', $collection['scopeField']);
        $this->assertSame('guardianRef', $collection['scopeClaim']);
        $this->assertSame([ParentPermissionSlips::ACTION], $collection['rowActions']);
    }//end testCollectionListsOpenRequestsThroughTheChildJoin()

    /**
     * Every column the list shows is a field the collection reads.
     *
     * @return void
     */
    public function testEveryColumnIsAReadField(): void
    {
        $collection = $this->slips->collections([])[0];

        foreach ($collection['columns'] as $column) {
            $this->assertContains($column['field'], $collection['fields']);
        }

        $this->assertContains('lifecycle', $collection['fields']);
        $this->assertContains('learnerRefs', $collection['fields']);
    }//end testEveryColumnIsAReadField()

    /**
     * The answer action posts to the receiver, only for an open request.
     *
     * @return void
     */
    public function testActionPostsToTheReceiverForOpenRequestsOnly(): void
    {
        $actions = $this->slips->actions();

        $this->assertCount(1, $actions);
        $action = $actions[0];
        $this->assertSame(ParentPermissionSlips::ACTION, $action['id']);
        $this->assertSame('endpoint-forward', $action['type']);
        $this->assertSame('POST', $action['method']);
        $this->assertSame('/apps/learniq/api/portal/permission-answers', $action['endpoint']);
        $this->assertSame('guardianRef', $action['subjectField']);
        $this->assertSame('permissionRequestId', $action['rowField']);
        $this->assertSame(['field' => 'lifecycle', 'in' => ['open']], $action['rowWhen']);
    }//end testActionPostsToTheReceiverForOpenRequestsOnly()

    /**
     * Each required field of the answer has a configured, required form field.
     *
     * @return void
     */
    public function testEveryRequiredAnswerFieldIsConfiguredAndRequired(): void
    {
        $action = $this->slips->actions()[0];

        $this->assertSame($action['fields'], $action['requiredFields']);
        foreach ($action['requiredFields'] as $field) {
            $this->assertArrayHasKey($field, $action['fieldConfigs']);
            $this->assertTrue($action['fieldConfigs'][$field]['required']);
        }
    }//end testEveryRequiredAnswerFieldIsConfiguredAndRequired()

    /**
     * The child picker is the shared guardian's-children picker, and the answer is yes or no.
     *
     * @return void
     */
    public function testChildPickerIsSharedAndAnswerIsYesOrNo(): void
    {
        $action = $this->slips->actions()[0];
        $children = new ParentPortalCollections();

        $this->assertSame($children->childCrossRef(), $action['crossRefs']['learnerRef']);
        $this->assertSame($children->childOptions(), $action['optionsProviders']['learnerRef']);

        $values = array_column($action['optionsProviders']['answer']['options'], 'value');
        $this->assertSame(['yes', 'no'], $values);
    }//end testChildPickerIsSharedAndAnswerIsYesOrNo()

    /**
     * The overview task block continues the block above it and reads the open requests by deadline.
     *
     * @return void
     */
    public function testTasksBlockHasNoLabelAndReadsTheCollectionByDeadline(): void
    {
        $block = $this->slips->tasksBlock();

        $this->assertSame('tasks', $block['type']);
        $this->assertArrayNotHasKey('label', $block);
        $this->assertSame(ParentPermissionSlips::COLLECTION, $block['collection']);
        $this->assertSame('respondBy', $block['dueField']);
        $this->assertSame(['title'], $block['titleFields']);
        $this->assertSame('Give permission: {title}', $block['titleTemplate']);
    }//end testTasksBlockHasNoLabelAndReadsTheCollectionByDeadline()
}//end class
