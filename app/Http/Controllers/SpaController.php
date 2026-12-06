<?php

namespace App\Http\Controllers;

use App\Services\SiteSettings;
use App\Support\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SpaController extends Controller
{
    public function __invoke(Request $request, SiteSettings $settings, Seo $seo): View
    {
        $brandName = $settings->brandName();
        $path = '/'.ltrim($request->path(), '/');

        [$title, $description] = match (true) {
            $path === '/' => [
                "{$brandName} — Senior Laravel & Full-Stack Engineer",
                'Production-grade Laravel 13, PHP 8.5 API architecture, React/TypeScript interfaces, digital commerce, and technical engineering writing.',
            ],
            $path === '/about' => [
                "About — {$brandName}",
                'Engineering background, systems architecture philosophy, and production experience.',
            ],
            $path === '/resume' => [
                "Resume & CV — {$brandName}",
                'ATS-friendly Senior Laravel Engineer resume, technical stack matrix, and downloadable CV.',
            ],
            str_starts_with($path, '/blog') => [
                "Engineering Blog — {$brandName}",
                'In-depth articles on Laravel architecture, database performance, security engineering, and TypeScript.',
            ],
            str_starts_with($path, '/marketplace') => [
                "Marketplace — {$brandName}",
                'Production-ready Laravel packages, architectures, and engineering kits with real payment checkout.',
            ],
            $path === '/social' => [
                "Social Hub — {$brandName}",
                'Unified social links, engineering dispatches, RSS feed, and developer channels.',
            ],
            default => [
                $brandName,
                'Senior Laravel Engineer portfolio, JSON REST API, technical publishing, and digital commerce platform.',
            ],
        };

        $seo->set([
            'title' => $title,
            'description' => $description,
        ]);

        return view('app', [
            'seo' => $seo,
            'brandName' => $brandName,
        ]);
    }
}
