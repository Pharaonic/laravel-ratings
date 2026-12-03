<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Ratings\Tests\Feature;

use InvalidArgumentException;
use Pharaonic\Laravel\Ratings\Models\Rating;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\Product;
use Pharaonic\Laravel\Ratings\Tests\Fixtures\User;
use Pharaonic\Laravel\Ratings\Tests\TestCase;
use UnexpectedValueException;

class LocalizationTest extends TestCase
{
    public function test_english_and_arabic_have_the_same_keys(): void
    {
        $english = require __DIR__.'/../../resources/lang/en/messages.php';
        $arabic = require __DIR__.'/../../resources/lang/ar/messages.php';

        $this->assertSame($this->keys($english), $this->keys($arabic));
    }

    public function test_every_placeholder_of_a_message_is_kept_in_arabic(): void
    {
        $english = require __DIR__.'/../../resources/lang/en/messages.php';
        $arabic = require __DIR__.'/../../resources/lang/ar/messages.php';

        foreach ($this->keys($english) as $key) {
            $this->assertSame(
                $this->placeholders((string) data_get($english, $key)),
                $this->placeholders((string) data_get($arabic, $key)),
                $key
            );
        }
    }

    public function test_messages_follow_the_current_locale(): void
    {
        $user = User::create();
        $product = Product::create();

        $this->app->setLocale('ar');
        $arabic = $this->messageOf(fn () => $user->rate($product, 7));

        $this->app->setLocale('en');
        $english = $this->messageOf(fn () => $user->rate($product, 7));

        $this->assertSame('التقييم [7] ليس على مقياس تقييم ['.Product::class.']: من 1 إلى 5 بخطوات مقدارها 1.', $arabic);
        $this->assertSame('The rating [7] is not on the rating scale of ['.Product::class.']: 1 to 5 in steps of 1.', $english);
    }

    public function test_an_application_can_override_a_message(): void
    {
        $this->app['translator']->addLines(['messages.comment_utf8' => 'Bad comment encoding.'], 'en', 'ratings');

        $this->assertSame('Bad comment encoding.', $this->messageOf(function () {
            $rating = new Rating;
            $rating->comment = "\xff";
        }));
    }

    public function test_configuration_errors_are_translated(): void
    {
        $this->app['config']->set('pharaonic.ratings.step', 0);
        $this->app->setLocale('ar');

        $message = $this->messageOf(fn () => User::create()->rate(Product::create(), 3), UnexpectedValueException::class);

        $this->assertSame('إعدادات pharaonic.ratings: min و max و step: يجب أن تكون الخطوة أكبر من 0.', $message);
    }

    /**
     * @param  class-string<\Throwable>  $type
     */
    private function messageOf(callable $callback, string $type = InvalidArgumentException::class): string
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            $this->assertInstanceOf($type, $exception);

            return $exception->getMessage();
        }

        $this->fail('No exception was thrown.');
    }

    /**
     * @param  array<mixed>  $messages
     * @return list<string>
     */
    private function keys(array $messages, string $prefix = ''): array
    {
        $keys = [];

        foreach ($messages as $key => $value) {
            $keys = is_array($value)
                ? array_merge($keys, $this->keys($value, $prefix.$key.'.'))
                : array_merge($keys, [$prefix.$key]);
        }

        sort($keys);

        return $keys;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $message): array
    {
        preg_match_all('/:[a-z_]+/', $message, $matches);
        $placeholders = array_values(array_unique($matches[0]));
        sort($placeholders);

        return $placeholders;
    }
}
