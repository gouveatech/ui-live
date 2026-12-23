<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

/** Synthetic data only: two fictitious tenants with generated customers and orders. No real person or company. */
final class Catalog
{
    public const TENANTS = [
        'aurora' => ['name' => 'Aurora Ateliê (fictício)', 'city' => 'Vila Aurora'],
        'boreal' => ['name' => 'Boreal Oficina (fictícia)', 'city' => 'Porto Boreal'],
    ];

    private const FIRST = ['Ana', 'Bruno', 'Carla', 'Diego', 'Elisa', 'Fábio', 'Gabriela', 'Heitor', 'Isabel', 'João', 'Lara', 'Marcos', 'Nina', 'Otávio', 'Paula', 'Rafael', 'Sofia', 'Tiago'];
    private const LAST = ['Teste', 'Exemplo', 'Demonstração', 'Fictício', 'Simulado', 'Amostra'];
    private const SEGMENTS = ['Varejo', 'Serviços', 'Indústria', 'Educação'];

    public static function has(string $tenant): bool
    {
        return isset(self::TENANTS[$tenant]);
    }

    public static function name(string $tenant): string
    {
        return self::TENANTS[$tenant]['name'] ?? '';
    }

    /** @return list<array{id: int, name: string, segment: string, city: string}> */
    public static function customers(string $tenant): array
    {
        $count = $tenant === 'aurora' ? 47 : 31;
        $offset = $tenant === 'aurora' ? 0 : 7;
        $city = self::TENANTS[$tenant]['city'] ?? '';
        $customers = [];
        for ($i = 1; $i <= $count; ++$i) {
            $customers[] = [
                'id' => $i,
                'name' => self::FIRST[($i + $offset) % count(self::FIRST)] . ' ' . self::LAST[($i * 5 + $offset) % count(self::LAST)] . ' ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'segment' => self::SEGMENTS[($i + $offset) % count(self::SEGMENTS)],
                'city' => $city,
            ];
        }

        return $customers;
    }

    /**
     * @return array{items: list<array{id: int, name: string, segment: string, city: string}>, total: int, pages: int, page: int}
     */
    public static function search(string $tenant, string $term, int $page, int $perPage = 10): array
    {
        $needle = mb_strtolower(trim($term), 'UTF-8');
        $matches = array_values(array_filter(
            self::customers($tenant),
            static fn (array $customer): bool => $needle === '' || str_contains(mb_strtolower($customer['name'] . ' ' . $customer['segment'], 'UTF-8'), $needle),
        ));
        $pages = max(1, (int) ceil(count($matches) / $perPage));
        $page = min(max(1, $page), $pages);

        return ['items' => array_slice($matches, ($page - 1) * $perPage, $perPage), 'total' => count($matches), 'pages' => $pages, 'page' => $page];
    }

    /** @return list<array{id: int, label: string, amount: string}> */
    public static function orders(string $tenant): array
    {
        $base = $tenant === 'aurora' ? 100 : 500;

        return [
            ['id' => $base + 1, 'label' => 'Pedido de amostra ' . ($base + 1), 'amount' => 'R$ 1.250,00'],
            ['id' => $base + 2, 'label' => 'Pedido de amostra ' . ($base + 2), 'amount' => 'R$ 980,40'],
            ['id' => $base + 3, 'label' => 'Pedido de amostra ' . ($base + 3), 'amount' => 'R$ 3.400,00'],
        ];
    }

    /** @return list<array{label: string, value: string}> synthetic indicators that change with each refresh */
    public static function indicators(string $tenant, int $revision): array
    {
        $seed = ($tenant === 'aurora' ? 3 : 11) + $revision * 7;

        return [
            ['label' => 'Pedidos hoje', 'value' => (string) (20 + $seed % 17)],
            ['label' => 'Em produção', 'value' => (string) (8 + $seed % 9)],
            ['label' => 'Entregues na semana', 'value' => (string) (41 + $seed % 23)],
            ['label' => 'Atualização', 'value' => '#' . $revision],
        ];
    }
}
