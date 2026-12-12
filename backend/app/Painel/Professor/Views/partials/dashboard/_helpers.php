<?php
$dashPreview = !empty($dashboard_preview);
$dashHref = $dashHref ?? static function (string $path) use ($dashPreview): string {
    if ($dashPreview) {
        return '#';
    }

    return URL . $path;
};
