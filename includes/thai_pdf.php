<?php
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
        'tempDir'=>sys_get_temp_dir().'/hospital_materials_mpdf',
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

