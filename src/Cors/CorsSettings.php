<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Cors;

use EugeneErg\Assert\Attributes as A;
use InvalidArgumentException;

/**
 * Whose pages may ask the application, besides those of its own domain.
 *
 * @internal
 */
final readonly class CorsSettings
{
    /** @var list<string> */
    public array $list;

    /**
     * @param string $origins "https://shop.example, https://admin.example", "*" for a page of any site, nothing for nobody
     *
     * @throws InvalidArgumentException
     */
    public function __construct(#[A\From('CORS_ORIGINS')] public string $origins = '')
    {
        $this->list = trim($origins) === '' ? [] : array_map(trim(...), explode(',', $origins));

        foreach ($this->isForAll() ? [] : $this->list as $origin) {
            if (preg_match('~^https?://([a-z0-9.-]+|\[[0-9a-f:.]+])(:\d+)?$~', $origin) !== 1) {
                throw new InvalidArgumentException("CORS_ORIGINS: \"{$origin}\" is no origin. A browser names it as \"https://shop.example\": in lower case, without a path and a slash at the end.");
            }
        }
    }

    public function isForAll(): bool
    {
        return $this->list === ['*'];
    }
}
