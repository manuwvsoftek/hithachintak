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
<?php
  $segment = trim(uri_string(), '/');
  $parts   = explode('/', $segment);
  $active  = $parts[1] ?? 'dashboard';
  // The first segment alone ($active) is 'reports' for the main Reports
  // page AND for each of its three Super Admin/Dev Admin-only links below
  // -- without this, all four light up together as one highlighted block,
  // reading as a submenu rather than four independent main-menu items.
  $activeSub = $parts[2] ?? '';
  $navLink = static function (string $path, string $label, string $module, string $minLevel = 'View') use ($active) {
      if (! (new \App\Models\RolePermissionModel())->atLeast(session('user_role'), $module, $minLevel)) {
          return '';
      }
      $key = $path === '' ? 'dashboard' : explode('/', $path)[0];
      $cls = $key === (($GLOBALS['__vhp_active'] ?? '')) ? 'side-link active' : 'side-link';

      // data-tour="<key>" lets the first-time guide (app.js) target this
      // same link — a role that can't see it (this whole function already
      // returned '' above) simply has no such element on the page, so the
      // guide's steps are automatically limited to what this role can
      // actually access, with no separate role list to keep in sync.
      return '<a class="' . $cls . '" href="' . site_url('admin/' . $path) . '" data-tour="' . $key . '">' . esc($label) . '</a>';
  };
  $GLOBALS['__vhp_active'] = $active === '' ? 'dashboard' : $active;
?>
<body<?= $active === '' || $active === 'dashboard' ? ' data-tour-auto' : '' ?>>
  <header class="topbar">
    <a class="brand" href="<?= site_url('admin') ?>">
      <span class="brand-mark"><img src="<?= base_url('assets/images/logo-placeholder.jpeg') ?>" alt=""></span>
      <span class="brand-text">
        <span class="brand-name">Hithachintak Abhiyan</span>
        <span class="brand-sub">Enrolment &middot; Collection &middot; Receipting</span>
      </span>
    </a>
    <div class="topbar-right">
       <a class="topbar-user" href="<?= site_url('account/profile') ?>" style="text-decoration:none;color:inherit" title="My Account" data-tour="account">
        <b><?= esc(session('user_name')) ?></b>
        <?= esc(\App\Entities\User::ROLE_LABELS[session('user_role')] ?? '') ?>
      </a>
      <button type="button" class="topbar-help" data-tour-replay title="Show the quick guide again">
        <span aria-hidden="true">?</span> Guide
      </button>
      <form action="<?= site_url('account/set-language') ?>" method="post" class="topbar-lang" style="margin:0" title="Language shown on the enrolment form and the member's receipt">
        <?= csrf_field() ?>
        <select name="lang" class="js-auto-submit">
          <?php foreach (\App\Libraries\Enrolment\I18n::languageOptions() as $code => $label): ?>
            <option value="<?= $code ?>" <?= (session('ui_language') ?? 'en') === $code ? 'selected' : '' ?>><?= esc($label) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <form action="<?= site_url('logout') ?>" method="post" style="margin:0">
        <?= csrf_field() ?>
        <button type="submit" class="logout-link">Sign out</button>
      </form>
    </div>
  </header>

  <div class="stage">
    <?= $this->include('partials/pwa_install_banner') ?>
    <div class="admin-shell">
      <nav class="admin-sidebar">
        <?= $navLink('', 'Dashboard', 'Dashboard', 'Own') ?>
        <?= $navLink('masters', 'Masters', 'Masters') ?>
        <?= $navLink('users', 'Users & Hierarchy', 'Users & Hierarchy') ?>
        <?= $navLink('enrolments', 'Enrolments', 'Enrolments', 'Own') ?>
        <?= $navLink('reports', 'Reports', 'Reports') ?>
         <?php if (in_array(session('user_role'), [\App\Entities\User::ROLE_SUPER_ADMIN, \App\Entities\User::ROLE_DEV_ADMIN], true)): ?>
          <a class="<?= $activeSub === 'management-dashboard' ? 'side-link active' : 'side-link' ?>" href="<?= site_url('admin/reports/management-dashboard') ?>">Analytics</a>
          <a class="<?= $activeSub === 'hithachintak-summary' ? 'side-link active' : 'side-link' ?>" href="<?= site_url('admin/reports/hithachintak-summary') ?>">Hithachintak Summary</a>
          <a class="<?= $activeSub === 'user-counts' ? 'side-link active' : 'side-link' ?>" href="<?= site_url('admin/reports/user-counts') ?>">User-wise Enrolment Counts</a>
        <?php endif; ?>
        <?= $navLink('settings', 'Settings & Integrations', 'Settings & Integrations', 'Full') ?>
      </nav>
      <main class="admin-main">
        <?= $this->include('partials/flash') ?>
        <?= $this->renderSection('content') ?>
      </main>
    </div>
  </div>
  <script src="<?= base_url('assets/js/app.js') ?>"></script>
  <?= $this->include('partials/pwa_register') ?>
</body>
</html>
