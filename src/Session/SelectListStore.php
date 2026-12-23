<?php

declare(strict_types=1);

namespace App\Session;

/** Options of the select fields that the user has on screen, which the search endpoint reads. */
final class SelectListStore
{
    private const KEY = '_maintenance_select_lists';
    private const LIFETIME = 7200;
    private const MAX_LISTS = 300;

    public function __construct(private readonly ErpSession $session)
    {
    }

    /** @param array<string, list<array{index: int, value: string, label: string}>> $lists options by search key */
    public function add(array $lists): void
    {
        $stored = $this->session->get(self::KEY) ?? [];
        foreach ($lists as $key => $options) {
            $stored[$key] = ['created' => time(), 'options' => $options];
        }
        $stored = array_filter($stored, static fn (array $list): bool => $list['created'] >= time() - self::LIFETIME);
        $this->session->set(self::KEY, \array_slice($stored, -self::MAX_LISTS, null, true));
    }

    /** @return list<array{index: int, value: string, label: string}>|null null when the list is unknown or has expired */
    public function find(string $key): ?array
    {
        $list = ($this->session->get(self::KEY) ?? [])[$key] ?? null;

        return null === $list || $list['created'] < time() - self::LIFETIME ? null : $list['options'];
    }
}
