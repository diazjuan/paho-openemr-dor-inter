<?php

/**
 * Merges the home cards declared by each feature's home.php.
 *
 * Cards are keyed by id. A later feature folder that returns a card with an
 * existing id replaces it, which is how a feature swaps a placeholder card
 * for its real page. Cards are sorted by order, then id.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Home;

final class HomeCards
{
    public const STYLES = ['primary', 'success', 'secondary'];
    public const REQUIRED = ['id', 'title', 'description', 'button', 'icon', 'url', 'acl'];

    /** @var array<string, array> Card id => card, sorted. */
    private array $cards = [];

    /** @var string|null Class implementing RecentPublicationsSource, last declaration wins. */
    private ?string $publicationsSource = null;

    /**
     * @param array<string, array> $featureArrays Feature folder => ['cards' => [...], 'recent_publications' => class-string].
     * @return self
     * @throws \LogicException When a card misses a field or uses an unknown style.
     */
    public static function fromFeatureArrays(array $featureArrays): self
    {
        $home = new self();
        foreach ($featureArrays as $feature => $data) {
            foreach ($data['cards'] ?? [] as $card) {
                $home->add((string)$feature, $card);
            }
            if (isset($data['recent_publications'])) {
                $home->publicationsSource = (string)$data['recent_publications'];
            }
        }
        uasort($home->cards, static fn(array $a, array $b): int => [$a['order'], $a['id']] <=> [$b['order'], $b['id']]);
        return $home;
    }

    /**
     * @return array<string, array> All cards in display order.
     */
    public function all(): array
    {
        return $this->cards;
    }

    /**
     * Cards the current user may open.
     *
     * @param callable(string, string): bool $aclCheck Usually AclMain::aclCheckCore.
     * @return list<array>
     */
    public function visible(callable $aclCheck): array
    {
        $visible = [];
        foreach ($this->cards as $card) {
            if ($aclCheck($card['acl'][0], $card['acl'][1])) {
                $visible[] = $card;
            }
        }
        return $visible;
    }

    /**
     * @return string|null Class name of the recent publications source, if a feature declared one.
     */
    public function publicationsSource(): ?string
    {
        return $this->publicationsSource;
    }

    private function add(string $feature, mixed $card): void
    {
        if (!is_array($card)) {
            throw new \LogicException("Invalid home card in feature $feature");
        }
        foreach (self::REQUIRED as $field) {
            if (empty($card[$field])) {
                throw new \LogicException("Home card in feature $feature misses '$field'");
            }
        }
        if (!is_array($card['acl']) || count($card['acl']) !== 2) {
            throw new \LogicException("Home card '{$card['id']}' needs acl [section, value]");
        }
        if (str_contains((string)$card['url'], '..') || preg_match('#^[a-z]+:|^/#i', (string)$card['url']) === 1) {
            throw new \LogicException("Home card '{$card['id']}' url must be relative to public/");
        }
        $card['style'] = in_array($card['style'] ?? 'primary', self::STYLES, true) ? ($card['style'] ?? 'primary') : 'primary';
        $card['order'] = (int)($card['order'] ?? 100);
        $card['feature'] = $feature;
        $this->cards[(string)$card['id']] = $card;
    }
}
