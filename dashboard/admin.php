<?php
require_once __DIR__ . '/../database/bootstrap.php';
require_once __DIR__ . '/../database/auth.php';
try {
    madar_start_session();
    $user = madar_current_user(madar_database(madar_config()));
    if ($user === null) {
        header('Location: login.php');
        exit;
    }
    $isAdmin = $user['role'] === 'admin';
} catch (Throwable $error) {
    error_log($error->getMessage());
    madar_json(503, ['message' => 'تحقّق من إعدادات الاتصال واستيراد مخطط القاعدة.']);
    exit;
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= madar_html(madar_csrf()) ?>">
  <title>لوحة التحكم | مدار تك</title>
  <script src="../theme.js"></script>
  <link rel="stylesheet" href="../brand.css">
  <link rel="stylesheet" href="admin.css">
  <script src="../site-data.js" defer></script>
  <script src="admin.js" defer></script>
</head>
<body>
  <header class="topbar">
    <div class="topbar-group">
      <button class="menu-toggle" type="button" aria-controls="dashboardSidebar" aria-expanded="false" aria-label="فتح القائمة">
        <span class="menu-lines" aria-hidden="true"><i></i><i></i><i></i></span>
      </button>
      <span class="breadcrumb">لوحة التحكم <span aria-hidden="true">/</span> <strong id="breadcrumb">نظرة عامة</strong></span>
    </div>
    <div class="topbar-group" id="headerActions">
      <button class="theme-toggle" type="button" aria-label="المظهر الداكن" aria-pressed="false">
        <span class="theme-switch" aria-hidden="true"><span></span></span><span class="theme-label">المظهر الداكن</span>
      </button>
      <a class="button secondary site-link" href="../index.html">عرض الموقع <span aria-hidden="true">↗</span></a>
      <form method="post" action="logout.php">
        <input type="hidden" name="csrf" value="<?= madar_html(madar_csrf()) ?>">
        <button class="button secondary" type="submit">خروج</button>
      </form>
    </div>
  </header>
  <div class="menu-backdrop" hidden></div>
  <aside class="sidebar" id="dashboardSidebar" hidden>
    <a class="brand" href="#overview"><b class="brand-mark" aria-hidden="true">م</b><span>مدار تك<small>لوحة التحكم</small></span></a>
    <nav aria-label="أقسام لوحة التحكم">
      <a href="#overview" data-view="overview" aria-current="page"><span aria-hidden="true">▦</span>نظرة عامة</a>
      <a href="#programs" data-view="programs"><span aria-hidden="true">◇</span>البرامج التدريبية</a>
      <a href="#services" data-view="services"><span aria-hidden="true">✳</span>الخدمات</a>
      <a href="#visibility" data-view="visibility"><span aria-hidden="true">◉</span>مراجعة الظهور</a>
      <a href="#site-preview" data-view="site-preview"><span aria-hidden="true">↗</span>معاينة الموقع</a>
      <a href="#settings" data-view="settings"><span aria-hidden="true">⚙</span>إعدادات التواصل</a>
      <?php if ($isAdmin): ?>
      <a href="users.php"><span aria-hidden="true">♙</span>المستخدمون والصلاحيات</a>
      <a href="#backup" data-view="backup"><span aria-hidden="true">⇅</span>النسخ الاحتياطي</a>
      <?php endif; ?>
    </nav>
    <p class="sidebar-note"><span aria-hidden="true"></span><bdi><?= madar_html($user['username']) ?></bdi> · <?= $isAdmin ? 'مدير' : 'محرر' ?></p>
  </aside>
  <main class="workspace" id="workspace">
    <div class="content">
      <header class="page-heading">
        <div><h1 id="pageTitle" tabindex="-1">نظرة عامة</h1><p id="pageDescription">تابع محتوى الموقع من مكان واحد.</p></div>
        <time id="today" class="date"></time>
      </header>
      <div id="feedback" role="status" aria-live="polite"></div>
      <section id="overview" class="view" aria-labelledby="pageTitle">
        <article class="welcome">
          <div><h2>إدارة محتوى مدار تك</h2><p>أضف البرامج والخدمات وحدد ما يظهر للزوار.</p><a class="button" href="#programs">إدارة البرامج <span aria-hidden="true">←</span></a></div>
        </article>
        <div class="stats" id="stats"></div>
        <div class="overview-panels">
          <article class="panel">
            <div class="panel-heading"><h2>ظهور المحتوى</h2></div>
            <div id="visibilitySummary"></div>
          </article>
          <article class="panel">
            <div class="panel-heading"><h2>البرامج الحالية</h2><a class="text-button" href="#programs">عرض الكل ←</a></div>
            <div id="recent"></div>
          </article>
        </div>
      </section>
      <section id="programs" class="view catalog" aria-labelledby="pageTitle" hidden></section>
      <section id="services" class="view catalog" aria-labelledby="pageTitle" hidden></section>
      <section id="visibility" class="view" aria-labelledby="pageTitle" hidden>
        <article class="panel">
          <div class="panel-heading">
            <h2>حالة البرامج والخدمات</h2>
            <label>عرض <select id="visibilityFilter">
              <option value="all">كل العناصر</option>
              <option value="hidden">المخفية</option>
              <option value="visible">الظاهرة</option>
            </select></label>
          </div>
          <p id="visibilityCount" class="catalog-summary" role="status"></p>
          <ul id="visibilityItems" class="items"></ul>
        </article>
      </section>
      <section id="site-preview" class="view" aria-labelledby="pageTitle" hidden>
        <article class="panel">
          <h2>أقسام الموقع</h2>
          <ul class="preview-links">
            <li><a href="../index.html#home"><strong>الرئيسية</strong><span>مراجعة واجهة الموقع</span></a></li>
            <li><a href="../index.html#about"><strong>عن مدار تك</strong><span>مراجعة تعريف المركز</span></a></li>
            <li><a href="../index.html#programs"><strong>البرامج التدريبية</strong><span>معاينة البرامج الظاهرة</span></a></li>
            <li><a href="../index.html#services"><strong>الخدمات</strong><span>معاينة الخدمات الظاهرة</span></a></li>
            <li><a href="../index.html#contact"><strong>التواصل</strong><span>مراجعة البيانات والنموذج</span></a></li>
          </ul>
        </article>
      </section>
      <section id="settings" class="view settings-layout" aria-labelledby="pageTitle" hidden>
        <article class="panel"><h2>بيانات التواصل</h2>
          <form id="settingsForm" class="form-grid"><label>البريد الإلكتروني<input name="email" type="email" required maxlength="200" dir="ltr"></label><label>اسم المستخدم على إنستغرام<input name="instagram" required pattern="[a-zA-Z0-9._]{1,30}" maxlength="30" dir="ltr"></label><label class="full">العنوان<input name="address" required maxlength="500"></label><label>رقم واتساب<input name="whatsapp" type="tel" pattern="[1-9][0-9]{6,14}" placeholder="970…" dir="ltr"><small>مع رمز الدولة، دون + أو مسافات. اتركه فارغًا لتعطيل الإرسال.</small></label><div class="full"><button class="button" type="submit">حفظ التغييرات</button></div></form>
        </article>
        <article class="panel contact-preview">
          <h2>معاينة بيانات التواصل</h2>
          <p>تتحدث المعاينة أثناء الكتابة. اضغط «حفظ التغييرات» لتحديث الموقع.</p>
          <dl>
            <div><dt>البريد الإلكتروني</dt><dd data-preview="email" dir="auto"></dd></div>
            <div><dt>إنستغرام</dt><dd data-preview="instagram" dir="auto"></dd></div>
            <div><dt>العنوان</dt><dd data-preview="address" dir="auto"></dd></div>
            <div><dt>واتساب</dt><dd data-preview="whatsapp" dir="auto"></dd></div>
          </dl>
        </article>
      </section>
      <?php if ($isAdmin): ?>
      <section id="backup" class="view" aria-labelledby="pageTitle" hidden>
        <article class="panel backup">
          <h2>نسخة من المحتوى</h2>
          <p id="backupSummary"></p>
          <p>يستبدل الاستيراد المحتوى المحفوظ في قاعدة البيانات بعد التأكيد.</p>
          <div class="actions">
            <button id="exportData" class="button secondary" type="button">↓ تصدير JSON</button>
            <label class="button secondary import-button">↑ استيراد JSON
              <input id="importData" type="file" accept="application/json,.json" aria-label="استيراد JSON">
            </label>
          </div>
        </article>
      </section>
      <?php endif; ?>
    </div>
  </main>
  <template id="catalogTemplate">
    <article class="panel">
      <div class="panel-heading"><h2 class="list-title"></h2><button class="button add-item" type="button"></button></div>
      <div class="filters">
        <label>بحث <input class="search" type="search" placeholder="ابحث بالاسم أو الوصف…"></label>
        <label>الحالة <select class="filter"><option value="all">كل الحالات</option><option value="published">ظاهر</option><option value="draft">مخفي</option></select></label>
        <label class="category-field">التصنيف <select class="category"></select></label>
        <label>الترتيب <select class="sort"><option value="site">ترتيب العرض في الموقع</option><option value="title">حسب العنوان</option></select></label>
      </div>
      <p class="catalog-summary" aria-live="polite"></p>
      <ul class="items"></ul>
      <p class="empty" hidden>لا توجد عناصر مطابقة. أضف محتوى جديدًا أو غيّر البحث.</p>
    </article>
  </template>
  <dialog id="editor" aria-labelledby="editorTitle"><form id="itemForm"><div class="panel-heading"><h2 id="editorTitle">إضافة عنصر</h2><button type="button" class="icon-button" id="closeEditor" aria-label="إغلاق">×</button></div><input name="id" type="hidden"><label>العنوان<input name="title" required maxlength="120"></label><label id="categoryLabel">التصنيف<input name="category" required maxlength="80"></label><label>الوصف<textarea name="description" required maxlength="2000" rows="4"></textarea></label><label class="checkbox"><input name="published" type="checkbox" checked> إظهار في الموقع</label><p id="editorFeedback" role="alert"></p><div class="actions"><button class="button" type="submit">حفظ العنصر</button><button class="button secondary" id="cancelEditor" type="button">إلغاء</button></div></form></dialog>

</body>
</html>
