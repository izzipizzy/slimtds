<?php

declare(strict_types=1);

use App\Admin\Repository\SettingsRepository;
use App\Pixel\ScriptController;
use App\Shared\Db\Connection;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

beforeEach(function (): void {
    $this->previousAppUrl = $_ENV['APP_URL'] ?? null;
    $_ENV['APP_URL'] = 'https://tds.test';
    $this->repo = new SettingsRepository(new Connection(pdo()));
    $this->repo->set('rrweb_sample_rate', '40');
    $this->tmp = tempnam(sys_get_temp_dir(), 'pjs');
    file_put_contents($this->tmp, 'console.log("pixel")');
    $this->ctrl = new ScriptController($this->tmp, $this->repo);
});

afterEach(function (): void {
    @unlink($this->tmp);
    if($this->previousAppUrl===null)unset($_ENV['APP_URL']);else $_ENV['APP_URL']=$this->previousAppUrl;
});

test('served p.js is prefixed with window.__slim rate config', function (): void {
    $req = (new ServerRequestFactory())->createServerRequest('GET', '/p.js');
    $resp = ($this->ctrl)($req, new Response());
    $body = (string)$resp->getBody();
    expect($body)->toContain('window.__slim=');
    expect($body)->toContain('"rate":40');
    expect($body)->toContain('console.log("pixel")');

    $expected = 'window.__slim=' . json_encode(['rate' => 40, 'pluginsUrl'=>'https://tds.test/plugins.js']) . ";\n" . 'console.log("pixel")';
    expect($resp->getHeaderLine('ETag'))->toBe('"' . md5($expected) . '"');
});

test('proxied pixel uses the configured TDS plugin origin', function (): void {
    $req=(new ServerRequestFactory())->createServerRequest('GET','https://lander.test/a/p.js?c=example&rec=0');
    $resp=($this->ctrl)($req,new Response());
    expect((string)$resp->getBody())->toContain('"pluginsUrl":"https:\/\/tds.test\/plugins.js"');
});

test('plugin content changes version its URL and pixel ETag', function (): void {
    $dir=sys_get_temp_dir().'/plugin-version-'.bin2hex(random_bytes(8));
    mkdir($dir);
    try {
        file_put_contents($dir.'/p.js','pixel');
        file_put_contents($dir.'/plugins.js','first plugin build');
        $controller=new ScriptController($dir.'/p.js',$this->repo);
        $request=(new ServerRequestFactory())->createServerRequest('GET','https://tds.test/p.js');
        $first=$controller($request,new Response());
        $version=substr(hash('sha256','first plugin build'),0,16);
        expect((string)$first->getBody())->toContain('/plugins.js?v='.$version);
        file_put_contents($dir.'/plugins.js','updated plugin build');
        $next=$controller($request->withHeader('If-None-Match',$first->getHeaderLine('ETag')),new Response());
        expect($next->getStatusCode())->toBe(200);
        expect($next->getHeaderLine('ETag'))->not->toBe($first->getHeaderLine('ETag'));
        expect((string)$next->getBody())->toContain('/plugins.js?v='.substr(hash('sha256','updated plugin build'),0,16));
    } finally {
        @unlink($dir.'/p.js');@unlink($dir.'/plugins.js');@rmdir($dir);
    }
});
