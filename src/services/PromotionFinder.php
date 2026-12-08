<?php

declare(strict_types=1);

namespace Dancecolor\Start\services;

use Dancecolor\Start\models\Category;
use Dancecolor\Start\models\Product;
use Dancecolor\Start\models\Promotion;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Поиск актуальных акций, действующих на товар.
 *
 * Учитывает активность акции и её диапазоны дат (по московскому времени),
 * связь акции с категориями many-to-many, действие акции на вложенные
 * категории, а также правило «если категория скрыта — её акция не применяется».
 */
final class PromotionFinder
{
    /**
     * @param array<int, Product>   $products   Товары каталога, ключ — идентификатор товара
     * @param array<int, Category>  $categories Категории каталога, ключ — идентификатор категории
     * @param array<int, Promotion> $promotions Акции каталога, ключ — идентификатор акции
     */
    public function __construct(
        private readonly array $products,
        private readonly array $categories,
        private readonly array $promotions,
    ) {
    }

    /**
     * Находит акции, действующие для товара с указанным идентификатором.
     *
     * Возвращённые акции отсортированы по убыванию приоритета: первая акция —
     * акция с наибольшим приоритетом. Возврат всех подходящих акций оставляет
     * возможность применения нескольких акций.
     *
     * @param int                    $productId Идентификатор товара
     * @param DateTimeImmutable|null $moment    Момент времени для проверки действия акции
     *
     * @return Promotion[] Список действующих акций, отсортированный по убыванию приоритета
     */
    public function findPromotionsForProduct(int $productId, ?DateTimeImmutable $moment = null): array
    {
        $product = $this->products[$productId] ?? null;

        if (!$product instanceof Product) {
            return [];
        }

        $moment ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow'));

        $productCategoryIds = $this->resolveProductCategoryIds($product);
        $activeCategoryIds = $this->filterActiveCategoryIds($productCategoryIds);

        $result = [];

        foreach ($this->promotions as $promotion) {
            if (!$promotion instanceof Promotion) {
                continue;
            }

            if (!$promotion->isActiveAt($moment)) {
                continue;
            }

            if (array_intersect($promotion->categoryIds, $activeCategoryIds) === []) {
                continue;
            }

            $result[] = $promotion;
        }

        usort(
            $result,
            static fn (Promotion $a, Promotion $b): int => $b->priority <=> $a->priority,
        );

        return $result;
    }

    /**
     * Выбирает одну акцию с наибольшим приоритетом для указанного товара.
     *
     * Реализует основной сценарий «применять только одну акцию в порядке
     * приоритета». Если акций нет — возвращает null.
     *
     * @param int                    $productId Идентификатор товара
     * @param DateTimeImmutable|null $moment    Момент времени для проверки действия акции
     */
    public function selectPromotionForProduct(int $productId, ?DateTimeImmutable $moment = null): ?Promotion
    {
        $promotions = $this->findPromotionsForProduct($productId, $moment);

        return $promotions[0] ?? null;
    }

    /**
     * Возвращает идентификаторы категорий товара вместе со всеми родительскими
     * категориями (действие акции распространяется на вложенные категории).
     *
     * @return int[] Уникальные идентификаторы категорий
     */
    private function resolveProductCategoryIds(Product $product): array
    {
        $collected = [];
        $queue = $product->categoryIds;

        while ($queue !== []) {
            $categoryId = (int) array_pop($queue);

            if (isset($collected[$categoryId])) {
                continue;
            }

            $collected[$categoryId] = true;

            $category = $this->categories[$categoryId] ?? null;

            if ($category instanceof Category && $category->parentId !== null) {
                $queue[] = $category->parentId;
            }
        }

        return array_keys($collected);
    }

    /**
     * Оставляет только идентификаторы видимых категорий.
     *
     * Скрытые и отсутствующие в каталоге категории отбрасываются.
     *
     * @param int[] $categoryIds Идентификаторы категорий
     *
     * @return int[] Идентификаторы активных категорий
     */
    private function filterActiveCategoryIds(array $categoryIds): array
    {
        $active = [];

        foreach ($categoryIds as $categoryId) {
            $category = $this->categories[$categoryId] ?? null;

            if ($category instanceof Category && $category->isActive) {
                $active[] = $categoryId;
            }
        }

        return $active;
    }
}
