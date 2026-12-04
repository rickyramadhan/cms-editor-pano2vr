<?php
declare(strict_types=1);

/**
 * Panorama Kalibrasi › Blur privasi: endpoint tab CMS. Daftar aksi di includes/panorama-blur-api.php,
 * antrean + penyimpanan di includes/panorama-blur.php, mesin di tools/panorama-blur/pblur.py.
 */
require_once __DIR__ . '/includes/bootstrap.php';   // sesi aman + login
require_once __DIR__ . '/project-manager.php';
require_once __DIR__ . '/includes/panorama-blur-api.php';

pbServe(
    static fn(string $locationId): ?string => pbTourDir((string) activeProject()['path'], $locationId),
    // Template dengan setup.json (mis. Badung): naikkan ?ts= di index.html tur supaya pano.xml baru (leveltileurl ?pb=) langsung terbaca, sama dengan Kalibrasi Hotspot.
    static function (string $tourDir): string {
        try {
            require_once __DIR__ . '/skin-templates.php';
            $templateId = projectSkinTemplateId(activeProject(), skinTemplateList());
            $setup = $templateId !== '' ? skinTemplateSetup($templateId) : null;
            if ($setup === null) return '';
            skinRunSetup($setup, $tourDir);
            return 'Cache tur diperbarui.';
        } catch (Throwable $e) {
            return 'Cache tur belum diperbarui: ' . $e->getMessage();
        }
    }
);
