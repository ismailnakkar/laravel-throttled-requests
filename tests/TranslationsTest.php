<?php

declare(strict_types=1);

namespace ThrottledRequests\Tests;

use Illuminate\Foundation\Application;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

final class TranslationsTest extends TestCase
{
    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function locales(): iterable
    {
        yield 'en' => ['en', 'Too many attempts. Please try again in 59 minutes.', 'Too many attempts. Please try again shortly.', 'You can try again in about 59 minutes.', 'You can try again shortly.'];
        yield 'fr' => ['fr', 'Trop de tentatives. Veuillez réessayer dans 59 minutes.', 'Trop de tentatives. Veuillez réessayer sous peu.', 'Vous pourrez réessayer dans environ 59 minutes.', 'Vous pourrez réessayer sous peu.'];
        yield 'es' => ['es', 'Demasiados intentos. Vuelve a intentarlo en 59 minutos.', 'Demasiados intentos. Vuelve a intentarlo en breve.', 'Puedes volver a intentarlo en aproximadamente 59 minutos.', 'Puedes volver a intentarlo en breve.'];
        yield 'ar' => ['ar', 'محاولات كثيرة جدًا. يرجى المحاولة مرة أخرى بعد 59 دقيقة.', 'محاولات كثيرة جدًا. يرجى المحاولة مرة أخرى بعد قليل.', 'يمكنك المحاولة مرة أخرى بعد نحو 59 دقيقة.', 'يمكنك المحاولة مرة أخرى بعد قليل.'];
    }

    #[DataProvider('locales')]
    public function test_each_locale_words_the_refusal_and_the_page(string $locale, string $refusal, string $refusalNoTime, string $page, string $pageNoTime): void
    {
        app()->setLocale($locale);

        $this->from('/form')->post('/throttled/3540')->assertSessionHas('error', $refusal);
        $this->from('/form')->post('/throttled')->assertSessionHas('error', $refusalNoTime);
        $this->get('/throttled/3540')->assertSee($page, escape: false);
        $this->get('/throttled')->assertSee($pageNoTime, escape: false);
    }

    #[DefineEnvironment('useAppLangPath')]
    public function test_an_app_override_rewords_one_line_and_keeps_the_rest(): void
    {
        $this->from('/form')->post('/throttled/30')->assertSessionHas('error', 'Slow down: try again in 30 seconds.');
        $this->from('/form')->post('/throttled')->assertSessionHas('error', 'Too many attempts. Please try again shortly.');
    }

    protected function useAppLangPath(Application $app): void
    {
        $app->useLangPath(__DIR__ . '/Fixtures/lang');
    }
}
