<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Services;

use function array_is_list;
use function json_encode;

class UnifiedLinksTest extends \PHPUnit\Framework\TestCase
{
    public function testNoLinks(): void
    {
        $entityData = array(
            'experiments_links' => array(),
            'items_links' => array(),
            'related_experiments_links' => array(),
            'related_items_links' => array(),
            'compounds_links' => array(),
        );
        $this->assertSame(array(), UnifiedLinks::fromEntityData($entityData));
    }

    public function testMergesInOrderAndKeepsProperties(): void
    {
        $entityData = array(
            'id' => 42,
            'experiments_links' => array(
                array('entityid' => 2, 'title' => 'Exp out B', 'type' => 'experiments'),
                array('entityid' => 1, 'title' => 'Exp out A', 'type' => 'experiments'),
            ),
            'items_links' => array(array('entityid' => 7, 'title' => 'Item out', 'is_bookable' => 0)),
            'related_experiments_links' => array(array('entityid' => 3, 'title' => 'Exp in')),
            // same numerical id as an outgoing experiment link, but another type: not merged
            'related_items_links' => array(array('entityid' => 1, 'title' => 'Item in')),
            'compounds_links' => array(array('id' => 7, 'name' => 'Sodium chloride', 'ghs_statements' => array())),
        );
        $before = $entityData;

        $links = UnifiedLinks::fromEntityData($entityData);

        $this->assertTrue(array_is_list($links));
        $this->assertSame(array(
            array('entityid' => 2, 'title' => 'Exp out B', 'type' => 'experiments', 'entity_type' => 'experiments', 'directionality' => 'outgoing'),
            array('entityid' => 1, 'title' => 'Exp out A', 'type' => 'experiments', 'entity_type' => 'experiments', 'directionality' => 'outgoing'),
            array('entityid' => 7, 'title' => 'Item out', 'is_bookable' => 0, 'entity_type' => 'items', 'directionality' => 'outgoing'),
            array('entityid' => 3, 'title' => 'Exp in', 'entity_type' => 'experiments', 'directionality' => 'incoming'),
            array('entityid' => 1, 'title' => 'Item in', 'entity_type' => 'items', 'directionality' => 'incoming'),
            array('id' => 7, 'name' => 'Sodium chloride', 'ghs_statements' => array(), 'entity_type' => 'compounds', 'directionality' => 'outgoing'),
        ), $links);
        // the source arrays are untouched
        $this->assertSame($before, $entityData);
    }

    public function testBidirectionalLinksAppearOnce(): void
    {
        $entityData = array(
            'experiments_links' => array(
                array('entityid' => 1, 'title' => 'Exp A', 'elabid' => 'abc'),
                array('entityid' => 2, 'title' => 'Exp B', 'elabid' => 'def'),
            ),
            'items_links' => array(array('entityid' => 5, 'title' => 'Item', 'elabid' => 'ghi')),
            'related_experiments_links' => array(
                array('entityid' => 4, 'title' => 'Exp D'),
                array('entityid' => 2, 'title' => 'Exp B'),
            ),
            'related_items_links' => array(array('entityid' => 5, 'title' => 'Item')),
            'compounds_links' => array(array('id' => 2, 'name' => 'Water')),
        );
        $before = $entityData;

        // at the position of the outgoing link and with its properties
        $this->assertSame(array(
            array('entityid' => 1, 'title' => 'Exp A', 'elabid' => 'abc', 'entity_type' => 'experiments', 'directionality' => 'outgoing'),
            array('entityid' => 2, 'title' => 'Exp B', 'elabid' => 'def', 'entity_type' => 'experiments', 'directionality' => 'bidirectional'),
            array('entityid' => 5, 'title' => 'Item', 'elabid' => 'ghi', 'entity_type' => 'items', 'directionality' => 'bidirectional'),
            array('entityid' => 4, 'title' => 'Exp D', 'entity_type' => 'experiments', 'directionality' => 'incoming'),
            array('id' => 2, 'name' => 'Water', 'entity_type' => 'compounds', 'directionality' => 'outgoing'),
        ), UnifiedLinks::fromEntityData($entityData));
        $this->assertSame($before, $entityData);
    }

    public function testEncodesAsJsonArray(): void
    {
        $this->assertSame('[]', json_encode(UnifiedLinks::fromEntityData(array())));
    }
}
