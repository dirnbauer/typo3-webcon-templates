<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Form\Event\BeforeEmailFinisherInitializedEvent;
use Webconsulting\WebconTemplates\Form\Model\ReceiverAddress;

/**
 * Setting-driven e-mail for the template forms (the lab's pattern: Desiderio's
 * desiderio.forms.* settings and its BeforeEmailFinisherInitializedEvent
 * listener). The definitions ship safe placeholders; on a template site
 * (settings webconTemplates.theme.slug set) this listener replaces them:
 *
 *   recipients forms@example.com    → webconTemplates.forms.receiverAddress/-Name
 *   senderAddress no-reply@example.com → webconTemplates.forms.senderAddress,
 *                                       else MAIL defaultMailFromAddress
 *   senderName                      → webconTemplates.forms.senderName
 *
 * Only placeholders are replaced: an address an editor typed in the Forms
 * module stays as it is. Without a real recipient no mail goes out at all:
 * the EmailToReceiver finisher (ReceiverEmailFinisher) is skipped when no
 * recipient is left that reaches a person (ReceiverAddress), so with an empty
 * receiverAddress setting the StoreSubmission record is the only copy. When a
 * mail does go out, this listener also drops reserved-domain recipients
 * (example.com …) next to the real ones.
 */
final class ConfigureTemplateFormEmail
{
    public const string RECIPIENT_PLACEHOLDER = 'forms@example.com';
    public const string SENDER_PLACEHOLDER = 'no-reply@example.com';

    #[AsEventListener('webcon-templates/configure-form-email')]
    public function __invoke(BeforeEmailFinisherInitializedEvent $event): void
    {
        $settings = self::settingsFor($event->getFinisherContext()->getRequest()->getAttribute('site'));
        if ($settings === null) {
            return;
        }
        $options = self::configure($event->getOptions(), $settings);
        $recipients = $options['recipients'] ?? null;
        if (is_array($recipients)) {
            $deliverable = ReceiverAddress::filter($recipients);
            if ($deliverable !== []) {
                $options['recipients'] = $deliverable;
            }
        }
        $event->setOptions($options);
    }

    /**
     * The webconTemplates.forms.* settings of a template site (one whose set
     * defines webconTemplates.theme.slug), or null for every other site, where
     * core's mail behaviour stays untouched.
     *
     * @return array{receiverAddress: string, receiverName: string, senderAddress: string, senderName: string, systemSender: string}|null
     */
    public static function settingsFor(mixed $site): ?array
    {
        if (!$site instanceof Site || self::setting($site, 'webconTemplates.theme.slug') === '') {
            return null;
        }

        return [
            'receiverAddress' => self::setting($site, 'webconTemplates.forms.receiverAddress'),
            'receiverName' => self::setting($site, 'webconTemplates.forms.receiverName'),
            'senderAddress' => self::setting($site, 'webconTemplates.forms.senderAddress'),
            'senderName' => self::setting($site, 'webconTemplates.forms.senderName'),
            'systemSender' => self::systemSender(),
        ];
    }

    /**
     * @param array<array-key, mixed> $options the finisher options
     * @param array{receiverAddress: string, receiverName: string, senderAddress: string, senderName: string, systemSender: string} $settings
     * @return array<array-key, mixed>
     */
    public static function configure(array $options, array $settings): array
    {
        $recipients = $options['recipients'] ?? null;
        if ($settings['receiverAddress'] !== '' && is_array($recipients) && array_keys($recipients) === [self::RECIPIENT_PLACEHOLDER]) {
            $options['recipients'] = [$settings['receiverAddress'] => $settings['receiverName'] !== '' ? $settings['receiverName'] : $settings['receiverAddress']];
        }
        if (($options['senderAddress'] ?? null) === self::SENDER_PLACEHOLDER) {
            $sender = $settings['senderAddress'] !== '' ? $settings['senderAddress'] : $settings['systemSender'];
            if ($sender !== '') {
                $options['senderAddress'] = $sender;
            }
        }
        if ($settings['senderName'] !== '') {
            $options['senderName'] = $settings['senderName'];
        }

        return $options;
    }

    private static function setting(Site $site, string $identifier): string
    {
        $value = $site->getSettings()->get($identifier, '');

        return is_scalar($value) ? trim((string)$value) : '';
    }

    /**
     * MAIL defaultMailFromAddress, without MailUtility's no-reply@<hostname>
     * guess (a made-up domain is no better than the placeholder).
     */
    private static function systemSender(): string
    {
        $address = $GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailFromAddress'] ?? '';

        return is_string($address) && filter_var($address, FILTER_VALIDATE_EMAIL) !== false ? $address : '';
    }
}
