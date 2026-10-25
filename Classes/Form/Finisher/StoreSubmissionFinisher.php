<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Finisher;

use Doctrine\DBAL\Types\Types;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Domain\Model\FileReference;
use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Form\Domain\Finishers\Exception\FinisherException;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use Webconsulting\WebconTemplates\Form\Model\SubmittedField;
use Webconsulting\WebconTemplates\Form\SubmissionSerializer;

/**
 * Stores one record per submission in webcon_templates_submission, in the
 * folder the `storagePid` option names (a template's "Form data" folder,
 * 7920-7929):
 *
 *     finishers:
 *       - identifier: StoreSubmission
 *         options:
 *           storagePid: 7920
 *
 * Finishers run only after every validator passed, so a submission whose
 * honeypot was filled never reaches this finisher. It checks once more and
 * stores nothing when a honeypot field carries a value. The values are kept
 * labelled (SubmissionSerializer); honeypot, static text and content elements
 * are left out. A storage folder that is missing or not a number stops the
 * form with the finisher error message (the e-mail is not sent either): a
 * misconfigured form must not look as if it worked.
 */
final class StoreSubmissionFinisher extends AbstractFinisher
{
    public const string TABLE = 'webcon_templates_submission';

    /** Element types without a submitted value of their own. */
    private const array SKIPPED_TYPES = ['Honeypot', 'StaticText', 'ContentElement', 'Page', 'SummaryPage', 'Fieldset', 'GridRow', 'GridColumn'];

    /**
     * @var array<string, mixed>
     */
    protected $defaultOptions = [
        'storagePid' => 0,
    ];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly SubmissionSerializer $serializer,
        private readonly Context $context,
    ) {}

    protected function executeInternal(): ?string
    {
        $storagePid = $this->storagePid();
        $formRuntime = $this->finisherContext->getFormRuntime();
        $formDefinition = $formRuntime->getFormDefinition();
        $values = $this->finisherContext->getFormValues();
        $honeypotType = (string)($formDefinition->getRenderingOptions()['honeypot']['formElementToUse'] ?? 'Honeypot');

        $fields = [];
        foreach ($formDefinition->getRenderablesRecursively() as $renderable) {
            if (!$renderable instanceof FormElementInterface) {
                continue;
            }
            $type = $renderable->getType();
            $value = $values[$renderable->getIdentifier()] ?? null;
            if ($type === $honeypotType) {
                if (SubmissionSerializer::normalise($value) !== '') {
                    // Validation stops a filled honeypot before any finisher; never store spam anyway.
                    $this->logger?->warning('A filled honeypot reached the StoreSubmission finisher; nothing was stored.', ['form' => $formDefinition->getIdentifier()]);
                    return null;
                }
                continue;
            }
            if (in_array($type, self::SKIPPED_TYPES, true)) {
                continue;
            }
            $properties = $renderable->getProperties();
            $options = is_array($properties['options'] ?? null) ? $properties['options'] : [];
            $attributes = is_array($properties['fluidAdditionalAttributes'] ?? null) ? $properties['fluidAdditionalAttributes'] : [];
            $fields[] = new SubmittedField(
                $renderable->getIdentifier(),
                $renderable->getLabel(),
                $type,
                $this->plainValue($value),
                $options,
                is_string($attributes['autocomplete'] ?? null) ? $attributes['autocomplete'] : '',
            );
        }

        $submission = $this->serializer->serialize($fields);
        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');
        $request = $this->finisherContext->getRequest();
        $site = $request->getAttribute('site');
        $routing = $request->getAttribute('routing');
        $contentObject = $request->getAttribute('currentContentObject');
        $elementUid = $contentObject instanceof ContentObjectRenderer && is_scalar($contentObject->data['uid'] ?? null) ? (string)$contentObject->data['uid'] : '';

        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        $connection->insert(self::TABLE, [
            'pid' => $storagePid,
            'crdate' => $now,
            'tstamp' => $now,
            'form_identifier' => mb_substr(self::definitionIdentifier($formDefinition->getIdentifier(), $elementUid), 0, 255),
            'form_label' => mb_substr($formDefinition->getLabel(), 0, 255),
            'site_identifier' => $site instanceof Site ? $site->getIdentifier() : '',
            'page_uid' => $routing instanceof PageArguments ? $routing->getPageId() : 0,
            'name' => $submission->name,
            'email' => $submission->email,
            // An array with the JSON type: the column is a JSON column, a pre-encoded string would be stored as a JSON string.
            'submitted_values' => $submission->values,
        ], [
            'submitted_values' => Types::JSON,
            'pid' => Connection::PARAM_INT,
            'crdate' => Connection::PARAM_INT,
            'tstamp' => Connection::PARAM_INT,
            'page_uid' => Connection::PARAM_INT,
        ]);
        $uid = (int)$connection->lastInsertId();
        $this->finisherContext->getFinisherVariableProvider()->add($this->shortFinisherIdentifier, 'uid', $uid);
        $this->logger?->info('Stored a form submission.', ['uid' => $uid, 'pid' => $storagePid, 'form' => $formDefinition->getIdentifier()]);

        return null;
    }

    /**
     * The definition's own identifier: the form plugin appends "-<content
     * element uid>" to keep HTML ids unique on a page.
     */
    public static function definitionIdentifier(string $runtimeIdentifier, string $elementUid): string
    {
        $suffix = '-' . $elementUid;

        return $elementUid !== '' && str_ends_with($runtimeIdentifier, $suffix) && strlen($runtimeIdentifier) > strlen($suffix)
            ? substr($runtimeIdentifier, 0, -strlen($suffix))
            : $runtimeIdentifier;
    }

    /**
     * @throws FinisherException
     */
    private function storagePid(): int
    {
        $option = $this->parseOption('storagePid');
        $pid = is_int($option) || (is_string($option) && preg_match('/^[1-9][0-9]*$/', $option) === 1) ? (int)$option : 0;
        if ($pid <= 0) {
            throw new FinisherException('The option "storagePid" of the StoreSubmission finisher must be the uid of a storage folder.', 1792100301);
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $exists = $queryBuilder
            ->count('uid')
            ->from('pages')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
        if ((int)$exists === 0) {
            throw new FinisherException(sprintf('The storage folder %d of the StoreSubmission finisher does not exist.', $pid), 1792100302);
        }

        return $pid;
    }

    /**
     * Uploads and other objects as text (the file name), everything else as sent.
     */
    private function plainValue(mixed $value): mixed
    {
        if (is_iterable($value) && !is_array($value)) {
            $list = [];
            foreach ($value as $item) {
                $list[] = $this->plainValue($item);
            }

            return $list;
        }
        if ($value instanceof FileReference) {
            $value = $value->getOriginalResource();
        }
        if ($value instanceof FileInterface) {
            return $value->getName();
        }

        return $value;
    }
}
