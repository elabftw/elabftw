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

use Elabftw\Enums\ApiEndpoint;
use Elabftw\Enums\LinkDirectionality;

use function array_column;
use function in_array;

/**
 * Merge the link arrays of an entity, as read by AbstractEntity::readOne(), into a single list.
 * It only reuses these arrays, which are already filtered on permissions and state:
 * it never reads links itself, so it cannot expose a link the requester cannot see.
 */
final class UnifiedLinks
{
    /**
     * Key of the source array in the entity data => type of the linked entity and direction of the link
     * The order of this list is the order of the unified array.
     *
     * @return array<string, array{ApiEndpoint, LinkDirectionality}>
     */
    public static function getMapping(): array
    {
        return array(
            'experiments_links' => array(ApiEndpoint::Experiments, LinkDirectionality::Outgoing),
            'items_links' => array(ApiEndpoint::Items, LinkDirectionality::Outgoing),
            'related_experiments_links' => array(ApiEndpoint::Experiments, LinkDirectionality::Incoming),
            'related_items_links' => array(ApiEndpoint::Items, LinkDirectionality::Incoming),
            // a compound is attached to the entity: from the entity, it is an outgoing link
            'compounds_links' => array(ApiEndpoint::Compounds, LinkDirectionality::Outgoing),
        );
    }

    /**
     * Each link keeps all its properties and gets entity_type and directionality
     * An entity linked in both directions appears once, as bidirectional: in place of its outgoing link and with its properties,
     * as these have all the properties of the incoming one, and more (elabid).
     *
     * @param array $entityData the entity as read by readOne()
     * @return list<array>
     */
    public static function fromEntityData(array $entityData): array
    {
        // ids of the linked entities, by direction and type
        $linkedIds = array();
        foreach (self::getMapping() as $key => [$entityType, $directionality]) {
            $linkedIds[$directionality->value][$entityType->value] = array_column($entityData[$key] ?? array(), 'entityid');
        }

        $links = array();
        foreach (self::getMapping() as $key => [$entityType, $directionality]) {
            $opposite = $directionality === LinkDirectionality::Outgoing ? LinkDirectionality::Incoming : LinkDirectionality::Outgoing;
            // compounds have no entityid and are never incoming: they cannot be bidirectional
            $oppositeIds = $linkedIds[$opposite->value][$entityType->value] ?? array();
            foreach ($entityData[$key] ?? array() as $link) {
                $isBidirectional = isset($link['entityid']) && in_array($link['entityid'], $oppositeIds, true);
                // listed once, in place of its outgoing link
                if ($isBidirectional && $directionality === LinkDirectionality::Incoming) {
                    continue;
                }
                $link['entity_type'] = $entityType->value;
                $link['directionality'] = $isBidirectional ? LinkDirectionality::Bidirectional->value : $directionality->value;
                $links[] = $link;
            }
        }
        return $links;
    }
}
