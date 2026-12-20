<?php
function hospitalPdfCache(): string {
    $roots = [ini_get('upload_tmp_dir'), sys_get_temp_dir()];
    foreach (array_unique(array_filter($roots)) as $root) {
        $path = rtrim($root, '/\\').'/hospital_materials_'.substr(hash('sha256', __DIR__), 0, 16);
        if (@is_link($path)) continue;
        if (!@is_dir($path) && !@mkdir($path, 0700) && !@is_dir($path)) continue;
        if (@is_writable($path)) return $path;
    }
    throw new RuntimeException('No writable temporary files directory for mPDF');
}

function hospitalPdf(string $format='A4'): \Mpdf\Mpdf {
    require_once __DIR__.'/../vendor/autoload.php';
    $defaultConfig = (new \Mpdf\Config\ConfigVariables())->getDefaults();
    $fontDirs = $defaultConfig['fontDir'];

    $defaultFontConfig = (new \Mpdf\Config\FontVariables())->getDefaults();
    $fontData = $defaultFontConfig['fontdata'];

    $customFontDir = __DIR__ . '/../assets/fonts';
    $mpdfConfig = [
        'mode'          => 'utf-8',
        'format'        => $format,
        'tempDir'=>hospitalPdfCache(),
        'defaultfooterfontsize'=>11,'defaultfooterfontstyle'=>'',
        'margin_left'   => 15,
        'margin_right'  => 15,
        'margin_top'    => 15,
        'margin_bottom' => 15,
        'margin_header' => 8,
        'margin_footer' => 8,
        'default_font_size' => 16,
    ];

    $mpdfConfig['fontDir'] = array_merge($fontDirs, [$customFontDir]);
    $mpdfConfig['fontdata'] = $fontData + [
            'hmsarabun' => [
                'R' => 'THSarabun.ttf',
                'B' => 'THSarabun Bold.ttf',
                'I'=>'THSarabun Italic.ttf','BI'=>'THSarabun BoldItalic.ttf',
            ]
        ];
    $mpdfConfig['default_font'] = 'hmsarabun';
    return new \Mpdf\Mpdf($mpdfConfig);
}

