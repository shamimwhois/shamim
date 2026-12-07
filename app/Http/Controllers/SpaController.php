<?php

namespace App\Http\Controllers;

use App\Services\SeoResolver;
use App\Services\SiteSettings;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Thin SPA entrypoint controller — delegates 100% of dynamic SEO metadata,
 * Schema.org structured data, and HTTP 404 resolution to SeoResolver.
 */
class SpaController extends Controller
{
    public function __invoke(
        Request $request,
        SiteSettings $settings,
        SeoResolver $seoResolver,
        Seo $seo,
    ): Response {
        $status = $seoResolver->resolve($request, $seo);

        $response = response()->view('app', [
            'seo' => $seo,
            'brandName' => $settings->brandName(),
            'appearance' => $settings->appearanceConfig(),
        ], $status);

        if ($seo->noindex) {
            $response->headers->set('X-Robots-Tag', $seo->robotsDirective());
        }

        return $response;
    }
}
