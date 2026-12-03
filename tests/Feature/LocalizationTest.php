<?php

declare(strict_types=1);

use Pharaonic\Laravel\Ratings\Models\Rating;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\Product;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\User;
use PHPUnit\Framework\Assert;

test('english and arabic have the same keys', function () {
    $english = require __DIR__.'/../../resources/lang/en/messages.php';
    $arabic = require __DIR__.'/../../resources/lang/ar/messages.php';

    $this->assertSame(ratingMessageKeys($english), ratingMessageKeys($arabic));
});

test('every placeholder of a message is kept in arabic', function () {
    $english = require __DIR__.'/../../resources/lang/en/messages.php';
    $arabic = require __DIR__.'/../../resources/lang/ar/messages.php';

    foreach (ratingMessageKeys($english) as $key) {
        $this->assertSame(
            ratingMessagePlaceholders((string) data_get($english, $key)),
            ratingMessagePlaceholders((string) data_get($arabic, $key)),
            $key
        );
    }
});

test('messages follow the current locale', function () {
    $user = User::create();
    $product = Product::create();

    $this->app->setLocale('ar');
    $arabic = ratingMessageOf(fn () => $user->rate($product, 7));

    $this->app->setLocale('en');
    $english = ratingMessageOf(fn () => $user->rate($product, 7));

    $this->assertSame('التقييم [7] ليس على مقياس تقييم ['.Product::class.']: من 1 إلى 5 بخطوات مقدارها 1.', $arabic);
    $this->assertSame('The rating [7] is not on the rating scale of ['.Product::class.']: 1 to 5 in steps of 1.', $english);
});

test('an application can override a message', function () {
    $this->app['translator']->addLines(['messages.comment_utf8' => 'Bad comment encoding.'], 'en', 'ratings');

    $this->assertSame('Bad comment encoding.', ratingMessageOf(function () {
        $rating = new Rating;
        $rating->comment = "\xff";
    }));
});

test('configuration errors are translated', function () {
    $this->app['config']->set('pharaonic.ratings.step', 0);
    $this->app->setLocale('ar');

    $message = ratingMessageOf(fn () => User::create()->rate(Product::create(), 3), UnexpectedValueException::class);

    $this->assertSame('إعدادات pharaonic.ratings: min و max و step: يجب أن تكون الخطوة أكبر من 0.', $message);
});

/**
 * The message of the exception the callback throws.
 *
 * @param  class-string<Throwable>  $type
 */
function ratingMessageOf(callable $callback, string $type = InvalidArgumentException::class): string
{
    try {
        $callback();
    } catch (Throwable $exception) {
        Assert::assertInstanceOf($type, $exception);

        return $exception->getMessage();
    }

    Assert::fail('No exception was thrown.');
}

/**
 * The dotted keys of a messages file, sorted.
 *
 * @param  array<mixed>  $messages
 * @return list<string>
 */
function ratingMessageKeys(array $messages, string $prefix = ''): array
{
    $keys = [];

    foreach ($messages as $key => $value) {
        $keys = is_array($value)
            ? array_merge($keys, ratingMessageKeys($value, $prefix.$key.'.'))
            : array_merge($keys, [$prefix.$key]);
    }

    sort($keys);

    return $keys;
}

/**
 * The placeholders of a message, sorted.
 *
 * @return list<string>
 */
function ratingMessagePlaceholders(string $message): array
{
    preg_match_all('/:[a-z_]+/', $message, $matches);
    $placeholders = array_values(array_unique($matches[0]));
    sort($placeholders);

    return $placeholders;
}
