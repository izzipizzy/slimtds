<?php

declare(strict_types=1);

use App\Plugin\ConversionPlugin;

function conversionConfig(): array
{
    $config = ['delay' => 8, 'inlineCount' => 3, 'formats' => ['popup', 'sticky', 'inline'], 'locales' => [
        'fi' => ['title' => 'Valitse', 'cta' => 'Jatka', 'dismiss' => 'Ei kiitos', 'close' => 'Sulje', 'details' => 'Ehdot',
            'offers' => [['label' => 'Kasino', 'value' => 'Bonus', 'url' => 'https://offers.test/fi']]],
    ]];
    $config['locales']['en'] = $config['locales']['fi'];
    return $config;
}

it('validates global conversion configuration without a campaign or pixel', function () {
    $config = (new ConversionPlugin())->configuration(json_encode(conversionConfig()));
    expect($config['inlineCount'])->toBe(3)->and($config['locales']['fi']['title'])->toBe('Valitse');
});

it('rejects unsafe offer protocols', function (string $url) {
    $data = conversionConfig();
    $data['locales']['fi']['offers'][0]['url'] = $url;
    expect(fn () => (new ConversionPlugin())->configuration(json_encode($data)))->toThrow(InvalidArgumentException::class);
})->with(['javascript:alert(1)', 'data:text/html,hi', '//offers.test', '/relative', 'file:///tmp/a']);

it('rejects invalid timing and insertion limits', function (string $key, int $value) {
    $data = conversionConfig();
    $data[$key] = $value;
    expect(fn () => (new ConversionPlugin())->configuration(json_encode($data)))->toThrow(InvalidArgumentException::class);
})->with([['delay', 0], ['delay', 301], ['inlineCount', 2], ['inlineCount', 6]]);

it('requires complete visitor language copy', function () {
    $data = conversionConfig();
    unset($data['locales']['fi']['close']);
    expect(fn () => (new ConversionPlugin())->configuration(json_encode($data)))->toThrow(InvalidArgumentException::class);
});


it('requires English as the fallback language', function () {
    $data = conversionConfig();
    unset($data['locales']['en']);
    expect(fn () => (new ConversionPlugin())->configuration(json_encode($data)))->toThrow(InvalidArgumentException::class);
});

it('ships 77 complete language templates including the requested major languages', function () {
    $locales = ConversionPlugin::defaultLocales();
    expect($locales)->toHaveCount(77);
    foreach (['en', 'es', 'fr', 'de', 'pt-br', 'ar', 'zh', 'ja', 'hi'] as $lang) {
        expect($locales)->toHaveKey($lang);
    }
    $data = conversionConfig();
    $data['locales'] = $locales;
    expect((new ConversionPlugin())->configuration(json_encode($data))['locales'])->toHaveCount(77);
});


it('selects currency from country and uses USD for unknown country', function () {
    expect(\App\Plugin\VisitorCurrency::forCountry('fi'))->toBe('EUR')
        ->and(\App\Plugin\VisitorCurrency::forCountry('GB'))->toBe('GBP')
        ->and(\App\Plugin\VisitorCurrency::forCountry('CA'))->toBe('CAD')
        ->and(\App\Plugin\VisitorCurrency::forCountry('JP'))->toBe('JPY')
        ->and(\App\Plugin\VisitorCurrency::forCountry(null))->toBe('USD')
        ->and(\App\Plugin\VisitorCurrency::forCountry('ZZ'))->toBe('USD');
});

it('validates explicit currency amounts and requires USD fallback for amount templates', function () {
    $data = conversionConfig();
    $data['locales']['en']['offers'][0]['value'] = '100% up to {amount}';
    $data['locales']['en']['offers'][0]['amounts'] = ['USD' => 500, 'EUR' => 450];
    expect((new ConversionPlugin())->configuration(json_encode($data))['locales']['en']['offers'][0]['amounts']['EUR'])->toBe(450);
    unset($data['locales']['en']['offers'][0]['amounts']['USD']);
    expect(fn () => (new ConversionPlugin())->configuration(json_encode($data)))->toThrow(InvalidArgumentException::class);
});

it('rejects invalid currency amounts', function (mixed $amount) {
    $data = conversionConfig();
    $data['locales']['en']['offers'][0]['amounts'] = ['USD' => $amount];
    expect(fn () => (new ConversionPlugin())->configuration(json_encode($data)))->toThrow(InvalidArgumentException::class);
})->with([-1, '500', null, 1000000000001]);
