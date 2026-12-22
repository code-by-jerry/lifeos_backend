<?php

declare(strict_types=1);

namespace App\Domain\Money\Import;

use App\Domain\Money\Models\Category;
use Illuminate\Support\Collection;

/**
 * Matches merchant descriptions and Paytm tags against a user's existing categories.
 */
final class CategoryAutoMatcher
{
    /**
     * @var array<string, list<string>>
     */
    private const array RULES = [
        'Food & Dining' => [
            'swiggy', 'bundl technologies', 'zomato', 'hotel', 'biryani', 'biriyani',
            'restaurant', 'tea time', 'chai', 'coffee', 'juice', 'cafe', 'bakery',
            'dominos', 'kfc', 'mcdonald', 'pizza',
        ],
        'Groceries' => [
            'maligai', 'mallikai', 'traders', 'supermarket', 'grocery', 'mart',
            'bigbasket', 'blinkit', 'zepto', 'instamart', 'dmart', 'reliance smart',
        ],
        'Transport' => [
            'transport', 'redbus', 'makemytrip', 'uber', 'ola', 'rapido', 'irctc',
            'metro', 'petrol', 'fuel', 'diesel', 'travel', 'bus', 'flight', 'indigo',
        ],
        'Bills & Utilities' => [
            'prepaid', 'postpaid', 'airtel', 'jio', 'vi ', 'vodafone', 'bsnl',
            'electric', 'eb bill', 'water', 'gas', 'broadband', 'bill payment',
            'recharge', 'wifi', 'act fibernet',
        ],
        'EMI & Loans' => [
            'kreditbee', 'mpokket', 'truecredits', 'loan', 'emi', 'insurance',
            'lic ', 'hdfc life', 'bajaj', 'navi', 'slice', 'financial services',
        ],
        'Shopping' => [
            'flipkart', 'amazon', 'myntra', 'ajio', 'meesho', 'garments', 'silks',
            'fashion', 'electronics', 'croma', 'store',
        ],
        'Entertainment' => [
            'spotify', 'netflix', 'prime video', 'hotstar', 'youtube', 'bookmyshow',
            'cinema', 'movie', 'gaming', 'steam',
        ],
        'Health' => [
            'hospital', 'pharmacy', 'medical', 'apollo', 'medplus', 'clinic',
            'doctor', 'diagnostic', 'health',
        ],
        'Salary' => ['salary', 'payroll'],
        'Freelance' => ['freelance', 'invoice', 'consulting'],
    ];

    /**
     * @param  Collection<int, Category>  $categories
     */
    public function match(
        Collection $categories,
        string $text,
        string $type,
        ?string $tag = null,
    ): ?Category {
        if ($type === 'transfer') {
            return null;
        }

        $haystack = strtolower(trim($text.' '.($tag ?? '')));
        if ($haystack === '') {
            return null;
        }

        foreach (self::RULES as $categoryName => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($haystack, $keyword)) {
                    $found = $categories->first(
                        fn (Category $c): bool => strtolower($c->name) === strtolower($categoryName)
                            && $c->type->value === ($type === 'income' ? 'income' : 'expense'),
                    );

                    if ($found instanceof Category) {
                        return $found;
                    }
                }
            }
        }

        return null;
    }
}
