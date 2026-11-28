<?php

namespace App\Notification\Service;

use App\Notification\Entity\EmailSetting;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Réglages des e-mails choisis dans Admin › Réglages › Les e-mails (28/11/2026) : activé ou non, délais, limite par jour.
 * Sans réglage, chaque e-mail garde son comportement d'origine. Lus une fois par requête ou par tournée.
 */
final class EmailSettings
{
    /** @var array<string, EmailSetting>|null */
    private ?array $cache = null;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<string, EmailSetting> */
    public function all(): array
    {
        if (null === $this->cache) {
            $this->cache = [];
            try {
                foreach ($this->em->getRepository(EmailSetting::class)->findAll() as $s) {
                    $this->cache[$s->getKey()] = $s;
                }
            } catch (\Throwable) {
                // Table absente (mise à jour en cours) : comportement d'origine
            }
        }

        return $this->cache;
    }

    public function get(string $key): ?EmailSetting
    {
        return $this->all()[$key] ?? null;
    }

    /** Le réglage d'un e-mail, créé au besoin (pour l'enregistrer). */
    public function forEdit(string $key): EmailSetting
    {
        $setting = $this->em->getRepository(EmailSetting::class)->find($key);
        if (null === $setting) {
            $setting = new EmailSetting($key);
            $this->em->persist($setting);
        }

        return $setting;
    }

    public function reset(): void
    {
        $this->cache = null;
    }

    /** Un e-mail « toujours envoyé » ne peut pas être coupé. */
    public function isEnabled(string $key): bool
    {
        return EmailRules::isLocked($key) || ($this->get($key)?->isEnabled() ?? true);
    }

    /** Délai réglé, ou valeur d'origine. */
    public function param(string $key, string $name): int
    {
        $rules = EmailRules::get($key);
        $owner = $rules['sameAs'] ?? $key;
        $def = EmailRules::get($owner)['params'][$name] ?? null;
        if (null === $def) {
            throw new \InvalidArgumentException('Délai inconnu : '.$key.'.'.$name);
        }
        $value = $this->get($owner)?->getParams()[$name] ?? $def[1];

        return max($def[2], min($def[3], (int) $value));
    }

    /** @return array<string, int> tous les délais d'un e-mail */
    public function params(string $key): array
    {
        $owner = EmailRules::get($key)['sameAs'] ?? $key;
        $out = [];
        foreach (EmailRules::get($owner)['params'] ?? [] as $name => $def) {
            $out[$name] = $this->param($owner, $name);
        }

        return $out;
    }

    /** Au plus N e-mails automatiques par jour et par membre (0 : pas de limite). */
    public function dailyCap(): int
    {
        return max(0, (int) ($this->get(EmailSetting::GLOBAL)?->getParams()['limite'] ?? 0));
    }
}
