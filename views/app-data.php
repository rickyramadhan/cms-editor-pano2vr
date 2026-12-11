<?php
// Hanya data halaman yang berubah; logika browser ada di assets/js/cms-app.js.
$cmsPageData = [
    'csrf' => $_SESSION['cms_csrf'],
    'translationTargets' => array_map(static fn(array $l): string => (string) ($l['translate'] ?? ''), $languageRegistry),
    'bulkDatabase' => $activeTab === 'dashboard' ? $database : (object) [],
    'skinTemplateId' => $skinTemplateId,
    'languageCodes' => array_keys($languageRegistry),
    'auditTours' => array_map(static fn(array $tour): array => ['id'=>$tour['id'],'name'=>$tour['name'],'score'=>$tour['score'],'missing'=>$tour['missing'] ?? []], $dashboardTours),
    'estDestinationUrls' => array_map(static fn(string $slug): string => 'https://jakarta.govirtual.id/' . $slug, EST_DESTINATIONS),
    'previewTourUrl' => isset($detectedTours[$selectedId]) ? projectUrl($detectedTours[$selectedId]['path'] . '/index.html') : '',
    'auditId' => $auditId,
    'panoLanguages' => $auditResult['languages'] ?? [],
    'panoTranslateTargets' => array_reduce(array_keys($languageRegistry), static function(array $map, string $code) use ($languageRegistry): array { $map[$code] = $languageRegistry[$code]['translate']; $map[$languageRegistry[$code]['pano']] = $languageRegistry[$code]['translate']; return $map; }, []),
    'otherTranslateTargets' => array_map(static fn(array $language): string => $language['translate'], array_filter($languageRegistry, static fn(string $code): bool => $code !== 'id', ARRAY_FILTER_USE_KEY)),
    'voiceDatabase' => $activeTab === 'voice' ? ((object) (isset($database[$selectedId]) ? [$selectedId => $database[$selectedId]] : [])) : (object) [],
    'oiDatabase' => $activeTab === 'object' ? ((object) (isset($oiDatabase[$selectedId]) ? [$selectedId => $oiDatabase[$selectedId]] : [])) : (object) [],
    'webElements' => $activeTab === 'object' ? ($selectedWebElements) : [],
    'objectHotspots' => $activeTab === 'object' ? ($selectedHotspots) : [],
    'oiPreviewBaseUrl' => $oiPreviewBaseUrl,
    'objectTourBaseUrl' => isset($detectedTours[$selectedId]) ? projectUrl(trim($detectedTours[$selectedId]['path'], '/') . '/') : '',
    'locationId' => $selectedId,
    'projectBaseUrl' => projectUrl(),
    'assetsDirectory' => $assetsDirectoryName,
    'voiceCodes' => array_map(static fn(array $language): string => $language['audio'], $languageRegistry),
    'voiceLabels' => cmsLanguages(),
    'voiceAudioFiles' => $voiceAudioAvailability,
    'voiceAudioMeta' => (object) $voiceAudioMeta,
    'voiceRtx' => $voiceRtxState,
    'oiRestoreInitial' => $activeTab === 'object' ? ($oiRestoreInitial ?? null) : null,
    'tourPath' => $detectedTours[$selectedId]['path'] ?? '',
];
?>
<script type="application/json" id="cmsPageData"><?= json_encode($cmsPageData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
