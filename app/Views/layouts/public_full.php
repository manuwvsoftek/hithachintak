<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="author" content="Shreedhar Bhat, Manu K, World Vision Softek">
  <title><?= esc($title ?? 'Hithachintak Abhiyan') ?></title>
  <link rel="icon" href="<?= base_url('assets/images/logo-placeholder.jpeg') ?>">
  <link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>?v=<?= filemtime(FCPATH . 'assets/css/app.css') ?>">
  <?= $this->include('partials/pwa_head') ?>
</head>
<body>
  <header class="topbar">
    <a class="brand" href="<?= base_url('/') ?>">
      <span class="brand-mark"><img src="<?= base_url('assets/images/logo-placeholder.jpeg') ?>" alt=""></span>
      <span class="brand-text">
        <span class="brand-name">Hithachintak Abhiyan</span>
        <span class="brand-sub">Member Self-Registration</span>
      </span>
    </a>
  </header>
  <div style="max-width:900px;margin:0 auto;width:100%;padding:16px;box-sizing:border-box">
    <?= $this->include('partials/flash') ?>
    <div class="panel">
      <?= $this->renderSection('content') ?>
    </div>
  </div>
  <?= $this->include('partials/pwa_register') ?>
</body>
</html>
