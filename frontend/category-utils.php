<?php

function defaultExpenseCategories(): array
{
    return ['Food', 'Transport', 'Shopping', 'Entertainment', 'Bills', 'Other'];
}

function isExpenseCategoryValid(
    PDO $database,
    int $userId,
    ?int $familyId,
    string $category
): bool {
    foreach (defaultExpenseCategories() as $defaultCategory) {
        if (strcasecmp($category, $defaultCategory) === 0) {
            return $category === $defaultCategory;
        }
    }

    $query = $familyId === null
        ? 'SELECT 1 FROM custom_categories WHERE user_id = :user_id
           AND family_id IS NULL AND name = :name'
        : 'SELECT 1 FROM custom_categories WHERE family_id = :family_id AND name = :name';
    $statement = $database->prepare($query);
    $statement->execute(
        $familyId === null
            ? ['user_id' => $userId, 'name' => $category]
            : ['family_id' => $familyId, 'name' => $category]
    );

    return (bool) $statement->fetchColumn();
}

function validCustomCategoryName(string $name): bool
{
    return preg_match("/^[\\p{L}\\p{N}][\\p{L}\\p{N} &'()._-]{0,39}$/u", $name) === 1;
}
