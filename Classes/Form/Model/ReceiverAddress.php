<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Model;

/**
 * Which e-mail recipients reach a person. The template forms ship with
 * example.com placeholders (RFC 2606); a template site mails only when its
 * settings or an editor named a real recipient, otherwise the EmailToReceiver
 * finisher is skipped and the stored submission is the copy that counts
 * (Architecture.md §3, forms storage, "E-mail").
 *
 * Reserved, never deliverable: example.com, example.net, example.org and their
 * sub-domains (RFC 2606), the top-level names .example, .test, .invalid and
 * .localhost (RFC 2606 / RFC 6761). Everything else that is a syntactically
 * valid address counts as real.
 */
final class ReceiverAddress
{
    private const array RESERVED_DOMAINS = ['example.com', 'example.net', 'example.org'];
    private const array RESERVED_TOP_LEVEL = ['example', 'test', 'invalid', 'localhost'];

    public static function isDeliverable(string $address): bool
    {
        $address = trim($address);
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $domain = strtolower(rtrim(substr($address, (int)strrpos($address, '@') + 1), '.'));
        foreach (self::RESERVED_DOMAINS as $reserved) {
            if ($domain === $reserved || str_ends_with($domain, '.' . $reserved)) {
                return false;
            }
        }
        $labels = explode('.', $domain);

        return !in_array(end($labels), self::RESERVED_TOP_LEVEL, true);
    }

    /**
     * @param iterable<string> $addresses resolved addresses (form value placeholders already replaced)
     */
    public static function anyDeliverable(iterable $addresses): bool
    {
        foreach ($addresses as $address) {
            if (self::isDeliverable($address)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The entries of a recipients option (`address => name`, or the list form
     * `[address, name]` / `address` that TypoScript overrides write) that are
     * deliverable or still a `{field}` placeholder (resolved from the
     * submission when the mail is built, so it cannot be judged here).
     *
     * @param array<array-key, mixed> $recipients
     * @return array<array-key, mixed>
     */
    public static function filter(array $recipients): array
    {
        $kept = [];
        foreach ($recipients as $key => $name) {
            $address = is_int($key) ? (is_array($name) ? ($name[0] ?? '') : $name) : $key;
            $address = is_scalar($address) ? trim((string)$address) : '';
            if (str_contains($address, '{') || self::isDeliverable($address)) {
                $kept[$key] = $name;
            }
        }

        return $kept;
    }
}
