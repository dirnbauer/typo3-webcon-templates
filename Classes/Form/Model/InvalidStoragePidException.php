<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Model;

final class InvalidStoragePidException extends \InvalidArgumentException
{
    public function __construct(public readonly string $token)
    {
        parent::__construct(
            $token === ''
                ? 'No storage folder given: enter page uids separated by commas, e.g. 7920,7921.'
                : sprintf('"%s" is not a page uid: storage folders are whole numbers separated by commas, e.g. 7920,7921.', $token),
            1792100201
        );
    }
}
