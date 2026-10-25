<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Finisher;

use Symfony\Component\Mime\Address;
use TYPO3\CMS\Form\Domain\Finishers\EmailFinisher;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;
use Webconsulting\WebconTemplates\Form\EventListener\ConfigureTemplateFormEmail;
use Webconsulting\WebconTemplates\Form\Model\ReceiverAddress;

/**
 * EmailToReceiver (core's EmailFinisher) that mails on a template site only
 * when someone named a real recipient. Registered as the implementation of the
 * EmailToReceiver finisher in Configuration/Form/WebconTemplates/config.yaml.
 *
 * On a template site (settings webconTemplates.theme.slug set) the finisher
 * applies the webconTemplates.forms.* settings the way ConfigureTemplateFormEmail
 * will (the placeholder forms@example.com becomes receiverAddress), resolves
 * the recipients as core does ({field} placeholders, invalid entries dropped)
 * and is skipped when none of them reaches a person (ReceiverAddress: example.com
 * and the other reserved names do not). An empty receiverAddress setting
 * therefore sends nothing; the StoreSubmission finisher before it has already
 * stored the submission, and the Confirmation finisher after it still runs.
 *
 * Every other site gets core's EmailFinisher unchanged.
 */
final class ReceiverEmailFinisher extends EmailFinisher
{
    public function isEnabled(): bool
    {
        if (!parent::isEnabled()) {
            return false;
        }
        $context = $this->finisherContext;
        if (!$context instanceof FinisherContext) {
            // Not executing (execute() sets the context before it asks): nothing to decide yet.
            return true;
        }
        $settings = ConfigureTemplateFormEmail::settingsFor($context->getRequest()->getAttribute('site'));
        if ($settings === null) {
            return true;
        }

        $options = $this->options;
        $this->options = ConfigureTemplateFormEmail::configure($options, $settings);
        try {
            $recipients = array_map(static fn (Address $address): string => $address->getAddress(), $this->getRecipients('recipients'));
        } finally {
            $this->options = $options;
        }
        if (ReceiverAddress::anyDeliverable($recipients)) {
            return true;
        }

        $this->logger?->info('EmailToReceiver skipped: no real recipient on this template site (set webconTemplates.forms.receiverAddress to mail submissions); the StoreSubmission record is the copy.', [
            // Counts only: a {email} recipient would be the visitor's address (the log never holds field values).
            'form' => $context->getFormRuntime()->getIdentifier(),
            'undeliverableRecipients' => count($recipients),
        ]);

        return false;
    }
}
