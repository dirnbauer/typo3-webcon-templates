<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Form\Event\BeforeEmailFinisherInitializedEvent;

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
 * module stays as it is. With nothing configured the placeholder stays; in
 * DDEV every mail ends in Mailpit, in the deployed lab in the mbox sink.
 */
final class ConfigureTemplateFormEmail
{
    public const string RECIPIENT_PLACEHOLDER = 'forms@example.com';
    public const string SENDER_PLACEHOLDER = 'no-reply@example.com';

    #[AsEventListener('webcon-templates/configure-form-email')]
    public function __invoke(BeforeEmailFinisherInitializedEvent $event): void
    {
        $site = $event->getFinisherContext()->getRequest()->getAttribute('site');
        if (!$site instanceof Site || self::setting($site, 'webconTemplates.theme.slug') === '') {
            return;
        }
        $options = self::configure($event->getOptions(), [
            'receiverAddress' => self::setting($site, 'webconTemplates.forms.receiverAddress'),
            'receiverName' => self::setting($site, 'webconTemplates.forms.receiverName'),
            'senderAddress' => self::setting($site, 'webconTemplates.forms.senderAddress'),
            'senderName' => self::setting($site, 'webconTemplates.forms.senderName'),
            'systemSender' => self::systemSender(),
        ]);
        $event->setOptions($options);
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
