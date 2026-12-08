<?php

declare(strict_types=1);

namespace Dancecolor\Start\models;

/**
 * Категория каталога (в том числе подкатегория).
 *
 * У категории есть название и видимость (активность).
 * Иерархия «категория → подкатегория» задаётся ссылкой на родителя.
 */
final class Category
{
    /**
     * @param int      $id       Идентификатор категории
     * @param string   $name     Название категории
     * @param bool     $isActive Видимость (активность) категории
     * @param int|null $parentId Идентификатор родительской категории (null для корневой)
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $isActive = true,
        public readonly ?int $parentId = null,
    ) {
    }

    /**
     * Является ли категория корневой.
     */
    public function isRoot(): bool
    {
        return $this->parentId === null;
    }
}
