<?php

declare(strict_types=1);
namespace App\Plugin;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class StudioController
{
    public function __invoke(Request $request, Response $response, string $file): Response
    {
        if($file==='library.json'){
            $data=Rotation::catalog();unset($data['templates'],$data['locales']);
            $query=$request->getQueryParams();
            if(array_key_exists('offers',$query)||array_key_exists('art',$query)){
                if(!is_string($query['offers']??null)||!is_string($query['art']??null)||strlen($query['offers'])>300||strlen($query['art'])>300)return $response->withStatus(422);
                $offers=array_slice(explode(',',$query['offers']),0,3);$art=array_slice(explode(',',$query['art']),0,3);
                $data=['offers'=>array_values(array_filter($data['offers'],fn($offer)=>in_array($offer['id'],$offers,true))),
                    'art'=>array_values(array_filter($data['art'],fn($image)=>in_array(pathinfo($image['file'],PATHINFO_FILENAME),$art,true)))];
                return $this->json($response,$data)->withHeader('Cache-Control','public, max-age=300')->withHeader('CDN-Cache-Control','no-store')->withHeader('Cloudflare-CDN-Cache-Control','no-store')->withHeader('X-Content-Type-Options','nosniff');
            }
            return $this->json($response,$data);
        }
        if($file==='locales.json'&&array_key_exists('lang',$request->getQueryParams())){
            $catalog=json_decode((string)file_get_contents(dirname(__DIR__,2).'/resources/offer-studio/locales.json'),true,32,JSON_THROW_ON_ERROR);
            $language=$request->getQueryParams()['lang'];
            $language=is_string($language)?strtolower($language):'en';
            if(!isset($catalog[$language]))$language='en';
            return $this->json($response,[$language=>$catalog[$language]])->withHeader('Cache-Control','public, max-age=300')->withHeader('CDN-Cache-Control','no-store')->withHeader('Cloudflare-CDN-Cache-Control','no-store')->withHeader('X-Content-Type-Options','nosniff');
        }
        if($file==='templates.json')return $this->json($response,Rotation::catalog()['templates']);
        if($file==='references.json')return $this->json($response,['profiles'=>[],'siteCount'=>0,'visitCount'=>0]);
        if($file==='fonts.css'){$response->getBody()->write("@import url('https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@500;600;650;700&family=Manrope:wght@400;500;600;700;800&display=swap');");return $response->withHeader('Content-Type','text/css');}
        if(!preg_match('~^(?:index\.html|editor\.html|(?:studio|rotation|runtime|comparison|i18n|locale-data|editor)\.js|(?:studio|preview|editor)\.css|(?:runtime\.html|locales\.json)|assets/[a-zA-Z0-9_-]+\.(?:png|webp|svg|jpg))$~D',$file))return $response->withStatus(404);
        $path=dirname(__DIR__,2).'/resources/offer-studio/'.$file;
        if(!is_file($path))return $response->withStatus(404);
        $types=['html'=>'text/html','js'=>'application/javascript','css'=>'text/css','json'=>'application/json','png'=>'image/png','webp'=>'image/webp','svg'=>'image/svg+xml','jpg'=>'image/jpeg'];
        $response->getBody()->write((string)file_get_contents($path));
        return $response->withHeader('Content-Type',($types[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream').'; charset=utf-8')->withHeader('X-Content-Type-Options','nosniff')->withHeader('Cache-Control','no-cache');
    }
    /** @param array<array-key, mixed> $data */
    private function json(Response $response,array $data): Response {$response->getBody()->write(json_encode($data,JSON_THROW_ON_ERROR));return $response->withHeader('Content-Type','application/json')->withHeader('Cache-Control','no-store');}
}
