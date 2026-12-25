<?php

declare(strict_types=1);

/**
 * @author Nicolas CARPi / Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

namespace Elabftw\Services;

use Elabftw\Elabftw\Db;
use Elabftw\Enums\Action;
use Elabftw\Models\OntologyProviders;
use Elabftw\Models\Users\Users;

class OntologyCacheTest extends \PHPUnit\Framework\TestCase
{
    private Db $Db;

    protected function setUp(): void
    {
        $this->Db = Db::getConnection();
        $this->Db->beginTransaction();
    }

    // the connection is a singleton: never leak the flag to the other tests
    protected function tearDown(): void
    {
        $this->Db->setReadOnly(false);
        $this->Db->rollBack();
    }

    public function testKeyDependsOnUrl(): void
    {
        $key = OntologyCache::getKey(1, 'https://a.example.org', 'search', array('q' => 'nucleus'));
        $this->assertSame($key, OntologyCache::getKey(1, 'https://a.example.org', 'search', array('q' => 'nucleus')));
        $this->assertNotSame($key, OntologyCache::getKey(1, 'https://b.example.org', 'search', array('q' => 'nucleus')));
    }

    public function testNothingIsWrittenInReadOnlySession(): void
    {
        $id = new OntologyProviders(new Users(1, 1))->postAction(Action::Create, array('name' => 'Cache test', 'base_url' => 'https://ols.example.org'));
        $Cache = new OntologyCache();
        $key = OntologyCache::getKey($id, 'https://ols.example.org', 'search', array('q' => 'nucleus'));

        // an impersonated session is read-only: this must not throw
        $this->Db->setReadOnly(true);
        $Cache->set($key, $id, array('label' => 'nucleus'), 60);
        $this->assertNull($Cache->get($key));

        $this->Db->setReadOnly(false);
        $Cache->set($key, $id, array('label' => 'nucleus'), 60);
        $this->assertSame(array('label' => 'nucleus'), $Cache->get($key));
    }
}
