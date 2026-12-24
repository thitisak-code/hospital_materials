<?php
// Local line icons for navigation and key actions, including offline workstations.
function uiIcon(string $key): string {
    static $paths = [
        'print'=>'M6 9V3h12v6 M6 18H3V9h18v9h-3 M6 14h12v7H6z M17 12h1',
        'trash'=>'M3 6h18 M9 6V3h6v3 M5 6l1 15h12l1-15 M10 10v7 M14 10v7',
        'cart'=>'M2 3h3l3 13h11l3-10H6 M10 20a1 1 0 1 1-2 0 1 1 0 1 1 2 0 M19 20a1 1 0 1 1-2 0 1 1 0 1 1 2 0',
        'home'=>'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'box'=>'M3 7l9-5 9 5v10l-9 5-9-5z M3 7l9 5 9-5 M12 12v10 M7.5 4.5l9 5',
        'transfer'=>'M3 7h17l-4-4 M21 17H4l4 4 M20 7l-4 4 M4 17l4-4',
        'file'=>'M8 5H5v16h14V5h-3 M9 3h6v4H9z M9 12h6 M9 16h4',
        'qr'=>'M3 9V4a1 1 0 0 1 1-1h5 M15 3h5a1 1 0 0 1 1 1v5 M3 15v5a1 1 0 0 0 1 1h5 M15 21h5a1 1 0 0 0 1-1v-5 M8 8h2v2H8z M14 8h2v2h-2z M8 14h2v2H8z M14 14v2h2',
        'hospital'=>'M3 21h18 M5 21V4h14v17 M10 21v-5h4v5 M12 7v6 M9 10h6',
        'time'=>'M3 11a9 9 0 1 1 2 7 M3 5v6h6 M12 7v5l4 2',
        'refill'=>'M3 7h18v14H3z M2 3h20v4H2z M12 11v6 M9 14h6',
        'chart'=>'M4 3v17h17 M9 15v-4 M14 15V6 M19 15V9',
        'folder'=>'M3 19V5h7l2 3h9v11z M3 11h18',
        'pdf'=>'M6 3h8l5 5v13H6z M14 3v6h5 M12 12v6 M9 15l3 3 3-3',
        'users'=>'M14 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0 M3 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2 M18 5q5 3 0 6 M19 15q3 1 3 5',
        'tags'=>'M3 3h9l10 10-9 9L3 12z M8 7a1 1 0 1 0 0 2 1 1 0 1 0 0-2',
        'truck'=>'M3 17V5h12v12H9 M15 9h4l3 5v3h-2 M9 18a2.5 2.5 0 1 1-5 0 2.5 2.5 0 1 1 5 0 M20 18a2.5 2.5 0 1 1-5 0 2.5 2.5 0 1 1 5 0',
        'settings'=>'M3 7h4m4 0h10M3 17h10m4 0h4 M11 7a2 2 0 1 1-4 0 2 2 0 1 1 4 0 M17 17a2 2 0 1 1-4 0 2 2 0 1 1 4 0',
        'menu'=>'M3 6h18 M3 12h18 M3 18h18',
        'close'=>'M6 6l12 12 M6 18 18 6',
        'exit'=>'M10 4H4v16h6 M10 12h11l-4-4 M21 12l-4 4',
        'alert'=>'M10.3 4a2 2 0 0 1 3.4 0l8.1 14a2 2 0 0 1-1.7 3H3.9a2 2 0 0 1-1.7-3z M12 9v5 M12 17v.1',
        'calendar'=>'M4 5h16v16H4z M8 3v4 M16 3v4 M4 10h16 M8 14h2 M14 14h2 M8 17h2',
        'plus'=>'M5 12h14 M12 5v14',
        'search'=>'M18 10.5a7.5 7.5 0 1 1-15 0 7.5 7.5 0 1 1 15 0 M16 16l5 5',
        'approved'=>'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0 M7.5 12l3 3 6-6',
        'rejected'=>'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0 M9 9l6 6 M15 9l-6 6',
        'eye'=>'M2 12Q12-4 22 12Q12 28 2 12z M15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0',
    ];
    return '<svg class="hm-icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="'.($paths[$key]??$paths['box']).'"/></svg>';
}
