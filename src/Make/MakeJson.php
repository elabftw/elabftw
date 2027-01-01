<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Make;

use Elabftw\Elabftw\BuildInfo;
use Elabftw\Exceptions\ForbiddenException;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Interfaces\StringMakerInterface;
use Elabftw\Models\AbstractEntity;
use Override;

use function json_encode;
use function ksort;
use function mb_strlen;

/**
 * Make a JSON export from one or several entities
 */
class MakeJson extends AbstractMake implements StringMakerInterface
{
    public function __construct(private array $entityArr, private bool $includeChangelog = true)
    {
        parent::__construct();
        $this->contentType = 'application/json';
    }

    /**
     * Get the name of the generated file
     */
    #[Override]
    public function getFileName(): string
    {
        return 'export-elabftw.json';
    }

    /**
     * Loop over each id and add it to the JSON
     * This could be called the main function.
     * The content is served as application/json with nosniff: a browser never renders it as HTML.
     *
     * @psalm-taint-escape html
     */
    #[Override]
    public function getFileContent(): string
    {
        $json = json_encode($this->getJsonContent(), JSON_THROW_ON_ERROR);
        $this->contentSize = mb_strlen($json);
        return $json;
    }

    public function getJsonContent(): array
    {
        $res = array();
        foreach ($this->entityArr as $entity) {
            try {
                $all = $this->getEntityData($entity);
                if (!$this->includeChangelog) {
                    unset($all['changelog']);
                }
                // add eLabFTW version number
                $all['elabftw_version'] = BuildInfo::VERSION;
                $all['elabftw_version_int'] = BuildInfo::VERSION_INT;
                ksort($all);
            } catch (ForbiddenException | ResourceNotFoundException) {
                continue;
            }
            $res[] = $all;
        }
        return $res;
    }

    protected function getEntityData(AbstractEntity $entity): array
    {
        return $entity->readOne();
    }
}
