<?php if(!isset($pdo,$title))exit; $flash=getFlash(); ?>
<!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="../assets/shell.css"><link rel="stylesheet" href="../assets/typography.css">
<style>
.portal{max-width:1280px;margin:auto;padding:clamp(14px,3vw,36px);color:#153c49}
.portal h1{font-size:30px;font-weight:700}.portal h2,.portal summary{font-size:21px;font-weight:600}
.portal section,.portal>details{background:white;border:1px solid #dce7ec;border-radius:16px;padding:20px;margin:16px 0;overflow-wrap:anywhere}
.portal .tiles,.portal form{display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr))}
.portal form{margin-top:12px;grid-template-columns:repeat(auto-fit,minmax(min(100%,160px),1fr));align-items:end}
.portal .actions{display:flex;flex-wrap:wrap;gap:14px;align-items:center;margin:12px 0}
.portal small,.portal a:not(.btn){color:#006b61}.portal .btn-success{background:#08685e}
.portal .scroll{max-height:460px;overflow:auto}.portal th{position:sticky;top:0;background:#eaf5f3}
.portal svg{width:22px;height:22px}.portal input,.portal select{min-width:0;width:100%;padding:8px;border:1px solid #bed4da;border-radius:8px}
</style></head><body><?php require __DIR__.'/navigation.php'; ?>
<main class="portal"><small><?= h(getSetting('hospital_name','โรงพยาบาล')) ?> / <?= isset($hub)?h($hub['code']):'Super Admin' ?></small>
<h1><?= h($title) ?></h1>
<?php if($flash): ?><div class="alert alert-<?= h($flash['type']) ?>"><?= h($flash['message']) ?></div><?php endif ?>
