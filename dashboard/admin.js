(() => {
  const $ = s => document.querySelector(s);
  const sidebar = $('#dashboardSidebar');
  const menuButton = $('.menu-toggle');
  const mobile = window.matchMedia('(max-width: 840px)');
  const backdrop = $('.menu-backdrop');
  const workspace = $('#workspace');
  const pageTitle = $('#pageTitle');

  function setMenuOpen(open) {
    if (!open && sidebar.contains(document.activeElement)) menuButton.focus();
    sidebar.hidden = !open;
    backdrop.hidden = !open || !mobile.matches;
    workspace.inert = open && mobile.matches;
    $('#headerActions').inert = workspace.inert;
    document.body.classList.toggle('menu-open', open);
    menuButton.setAttribute('aria-expanded', String(open));
    menuButton.setAttribute('aria-label', open ? 'إغلاق القائمة' : 'فتح القائمة');
  }

  setMenuOpen(!mobile.matches);
  mobile.addEventListener('change', () => setMenuOpen(!mobile.matches));
  menuButton.addEventListener('click', () => {
    const opening = sidebar.hidden;
    setMenuOpen(opening);
    if (opening && mobile.matches) sidebar.querySelector('[aria-current="page"]').focus();
  });
  backdrop.addEventListener('click', () => setMenuOpen(false));
  document.addEventListener('keydown', event => {
    if (event.key === 'Tab' && workspace.inert) {
      const links = sidebar.querySelectorAll('a');
      const lastLink = links[links.length - 1];
      if (event.shiftKey && document.activeElement === menuButton) {
        event.preventDefault();
        lastLink.focus();
      } else if (!event.shiftKey && document.activeElement === lastLink) {
        event.preventDefault();
        menuButton.focus();
      }
    }
    if (event.key === 'Escape' && !sidebar.hidden && !$('#editor').open &&
        (mobile.matches || sidebar.contains(event.target) || event.target === menuButton)) {
      setMenuOpen(false);
      menuButton.focus();
    }
  });

  const isAdmin = Boolean($('#backup'));
  const pages = {
    overview: ['نظرة عامة', 'تابع محتوى الموقع من مكان واحد.'],
    programs: ['البرامج التدريبية', 'أضف برامج الموقع وعدّل محتواها وحالة ظهورها.'],
    services: ['الخدمات', 'أدر الخدمات التي تعرضها على الموقع.'],
    visibility: ['مراجعة الظهور', 'راجع حالة البرامج والخدمات وغيّر ظهورها على الموقع.'],
    'site-preview': ['معاينة الموقع', 'افتح القسم الذي تريد مراجعته في الموقع.'],
    settings: ['إعدادات التواصل', 'حدّث بيانات التواصل التي تظهر على الموقع.'],
    backup: ['النسخ الاحتياطي', 'احتفظ بنسخة من محتوى الموقع أو استعد نسخة محفوظة.']
  };
  const catalogs = {};
  let data;
  let revision;
  let saving = false;
  let view;

  function currentPage() {
    const route = location.hash.slice(1);
    return Object.hasOwn(pages, route) && (route !== 'backup' || isAdmin) ? route : 'overview';
  }

  const escape = value => String(value).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const badge = item => `<span class="badge ${item.published?'':'draft'}">${item.published?'ظاهر':'مخفي'}</span>`;
  function feedback(text,error=false){$('#feedback').textContent=text;$('#feedback').classList.toggle('error',error);}
  async function save(next) {
    if (saving) return false;
    saving = true;
    try {
      ({data, revision} = await MadarData.save(next, revision));
      feedback('تم حفظ التغييرات في قاعدة البيانات.');
      return true;
    } catch (error) {
      feedback('تعذّر الحفظ: ' + error.message, true);
      return false;
    } finally {
      saving = false;
    }
  }
  function render(){
    if (!data) return;
    if (view === 'overview') {
      const stats = [
        ['البرامج التدريبية', data.programs.length],
        ['الخدمات', data.services.length],
        ['العناصر الظاهرة', [...data.programs, ...data.services].filter(item => item.published).length]
      ];
      $('#stats').innerHTML = stats.map(([label, count]) =>
        `<article class="stat"><small>${label}</small><strong>${count.toLocaleString('ar')}</strong></article>`).join('');
      $('#visibilitySummary').innerHTML = ['programs', 'services'].map(type => {
        const total = data[type].length;
        const visible = data[type].filter(item => item.published).length;
        return `<div class="visibility-row">
          <a class="text-button" href="#${type}">${pages[type][0]}</a>
          <meter min="0" max="${Math.max(1, total)}" value="${visible}" aria-label="${pages[type][0]} الظاهرة"></meter>
          <small>${visible.toLocaleString('ar')} ظاهر · ${(total - visible).toLocaleString('ar')} مخفي</small>
        </div>`;
      }).join('');
      $('#recent').innerHTML = data.programs.slice(0, 4).map(item =>
        `<div class="recent-row"><div><strong>${escape(item.title)}</strong><small>${escape(item.category)}</small></div>${badge(item)}</div>`
      ).join('') || '<p class="empty">لا توجد برامج بعد.</p>';
    }

    if (view === 'visibility') renderVisibility();

    if (view === 'backup') {
      $('#backupSummary').textContent = `تشمل النسخة ${data.programs.length.toLocaleString('ar')} من البرامج و${data.services.length.toLocaleString('ar')} من الخدمات وبيانات التواصل.`;
    }

    const catalog = catalogs[view];
    if (catalog) {
      const query = catalog.search.value.trim().toLowerCase();
      const filter = catalog.filter.value;
      const collection = data[view];
      const previousCategory = catalog.category.value;
      if (view === 'programs') {
        const categories = [...new Set(collection.map(item => item.category).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'ar'));
        catalog.category.replaceChildren(new Option('كل التصنيفات', ''), ...categories.map(value => new Option(value, value)));
        catalog.category.value = categories.includes(previousCategory) ? previousCategory : '';
      }
      const items = collection.filter(item =>
        `${item.title} ${item.description} ${item.category}`.toLowerCase().includes(query) &&
        (filter === 'all' || item.published === (filter === 'published')) &&
        (!catalog.category.value || item.category === catalog.category.value)
      );
      if (catalog.sort.value === 'title') items.sort((a, b) => a.title.localeCompare(b.title, 'ar'));
      catalog.summary.textContent = `عرض ${items.length.toLocaleString('ar')} من ${collection.length.toLocaleString('ar')}`;
      catalog.items.innerHTML = items.map(item => `
        <li class="item">
          <div class="item-description"><strong>${escape(item.title)}</strong><small>${escape(item.category)}</small><small>${escape(item.description)}</small></div>
          ${badge(item)}
          <div class="actions">
            <button class="row-action" data-action="edit" data-id="${escape(item.id)}">تعديل</button>
            <button class="row-action" data-action="toggle" data-id="${escape(item.id)}">${item.published ? 'إخفاء' : 'إظهار'}</button>
            ${isAdmin ? `<button class="row-action danger" data-action="delete" data-id="${escape(item.id)}">حذف</button>` : ''}
          </div>
        </li>`).join('');
      catalog.empty.hidden = items.length > 0;
    }
  }

  function renderVisibility() {
    const filter = $('#visibilityFilter').value;
    const rows = ['programs', 'services'].flatMap(type =>
      data[type].filter(item => filter === 'all' || item.published === (filter === 'visible'))
        .map(item => ({type, item}))
    );
    $('#visibilityCount').textContent = rows.length
      ? `العناصر المعروضة: ${rows.length.toLocaleString('ar')}`
      : 'لا توجد عناصر بهذه الحالة.';
    $('#visibilityItems').innerHTML = rows.map(({type, item}) => {
      const action = item.published ? 'إخفاء' : 'إظهار';
      return `<li class="item">
        <div class="item-description"><strong>${escape(item.title)}</strong><small>${pages[type][0]}</small></div>
        ${badge(item)}
        <button type="button" class="row-action" data-type="${type}" data-id="${escape(item.id)}"
          aria-label="${action} ${escape(item.title)}">${action}</button>
      </li>`;
    }).join('');
  }

  $('#visibilityFilter').addEventListener('change', renderVisibility);
  $('#visibilityItems').addEventListener('click', async event => {
    const button = event.target.closest('button[data-id]');
    if (!button) return;
    const {type, id} = button.dataset;
    if (!(await toggleVisibility(type, id)) || view !== 'visibility') return;
    renderVisibility();
    const replacement = [...$('#visibilityItems').querySelectorAll('button')].find(
      control => control.dataset.type === type && control.dataset.id === id
    );
    (replacement || $('#visibilityFilter')).focus();
  });

  function toggleVisibility(type, id) {
    const next = structuredClone(data);
    const item = next[type].find(entry => entry.id === id);
    if (!item) return false;
    item.published = !item.published;
    return save(next);
  }

  function previewSettings() {
    const values = new FormData($('#settingsForm'));
    document.querySelectorAll('[data-preview]').forEach(field => {
      field.textContent = values.get(field.dataset.preview).trim() ||
        (field.dataset.preview === 'whatsapp' ? 'غير مفعّل' : '—');
    });
  }

  $('#settingsForm').addEventListener('input', previewSettings);

  function loadSettings() {
    for (const [name, value] of Object.entries(data.settings)) {
      if ($('#settingsForm').elements[name]) $('#settingsForm').elements[name].value = value;
    }
    previewSettings();
  }

  function navigate(focusHeading = false) {
    if ($('#editor').open) $('#editor').close();
    view = currentPage();
    document.querySelectorAll('.view').forEach(section => { section.hidden = !data || section.id !== view; });
    document.querySelectorAll('[data-view]').forEach(link => {
      if (link.dataset.view === view) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    });
    const [title, description] = pages[view];
    $('#breadcrumb').textContent = pageTitle.textContent = title;
    $('#pageDescription').textContent = description;
    document.title = `${title} | مدار تك`;
    if (data) {
      feedback('');
      if (view === 'settings') loadSettings();
    }
    render();
    if (focusHeading) {
      pageTitle.focus({preventScroll: true});
      window.scrollTo(0, 0);
    }
  }

  const today = new Date();
  $('#today').dateTime = new Intl.DateTimeFormat('sv-SE', {timeZone: 'Asia/Riyadh'}).format(today);
  $('#today').textContent = new Intl.DateTimeFormat('ar', {dateStyle: 'long', timeZone: 'Asia/Riyadh'}).format(today);

  for (const [name, addLabel] of [['programs', 'إضافة برنامج'], ['services', 'إضافة خدمة']]) {
    const section = document.getElementById(name);
    section.append($('#catalogTemplate').content.cloneNode(true));
    const find = selector => section.querySelector(selector);
    find('.list-title').textContent = name === 'programs' ? 'قائمة البرامج' : 'قائمة الخدمات';
    find('.add-item').textContent = '+ ' + addLabel;
    find('.add-item').addEventListener('click', () => edit());
    find('.category-field').hidden = name !== 'programs';
    const catalog = {
      search: find('.search'), filter: find('.filter'), category: find('.category'), sort: find('.sort'),
      summary: find('.catalog-summary'), items: find('.items'), empty: find('.empty')
    };
    catalogs[name] = catalog;
    catalog.search.addEventListener('input', render);
    for (const control of [catalog.filter, catalog.category, catalog.sort]) control.addEventListener('change', render);
    catalog.items.addEventListener('click', changeItem);
  }

  sidebar.addEventListener('click', event => {
    const link = event.target.closest('a[href^="#"]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || !mobile.matches) return;
    setMenuOpen(false);
    if (link.hash === location.hash) pageTitle.focus({preventScroll: true});
  });
  window.addEventListener('hashchange', () => {
    if (mobile.matches) setMenuOpen(false);
    navigate(true);
  });

  function edit(item){
    if (saving) return;
    $('#editorFeedback').textContent = '';
    const form=$('#itemForm');form.reset();form.elements.id.value=item?.id||'';
    for(const name of ['title','category','description'])form.elements[name].value=item?.[name]||'';
    form.elements.published.checked=item?.published??true;
    const kind = view === 'programs' ? 'برنامج تدريبي' : 'خدمة';
    $('#categoryLabel').firstChild.textContent = view === 'programs' ? 'التصنيف' : 'رمز الخدمة';
    $('#editorTitle').textContent = (item ? 'تعديل ' : 'إضافة ') + kind;
    $('#editor').showModal();form.elements.title.focus();
  }
  for(const selector of ['#closeEditor','#cancelEditor'])$(selector).addEventListener('click',()=>$('#editor').close());
  $('#itemForm').addEventListener('submit', async event =>{
    event.preventDefault();
    if (saving) return;
    const form=event.currentTarget;
    const item={id:form.elements.id.value||crypto.randomUUID?.() || crypto.getRandomValues(new Uint32Array(4)).join('-'),title:form.elements.title.value.trim(),category:form.elements.category.value.trim(),description:form.elements.description.value.trim(),published:form.elements.published.checked};
    const next=structuredClone(data),index=next[view].findIndex(x=>x.id===item.id);
    if(index<0)next[view].push(item);else next[view][index]=item;
    if (await save(next)) {
      $('#editor').close();
      render();
    } else {
      $('#editorFeedback').textContent = $('#feedback').textContent;
    }
  });
  async function changeItem(event) {
    if (saving) return;
    const button=event.target.closest('[data-action]');if(!button)return;
    const item=data[view].find(x=>x.id===button.dataset.id);if(!item)return;
    if(button.dataset.action==='edit'){edit(item);return;}
    if(button.dataset.action==='delete'&&!confirm('حذف «'+item.title+'»؟ لا يمكن التراجع عن الحذف.'))return;
    if (button.dataset.action === 'toggle') {
      if (await toggleVisibility(view, item.id)) render();
      return;
    }
    const next = structuredClone(data);
    next[view] = next[view].filter(entry => entry.id !== item.id);
    if (await save(next)) render();
  }
  $('#settingsForm').addEventListener('submit',event=>{event.preventDefault();const next=structuredClone(data);next.settings=Object.fromEntries(new FormData(event.currentTarget));for(const k in next.settings)next.settings[k]=next.settings[k].trim();save(next);});
  $('#exportData')?.addEventListener('click',()=>{
    const url=URL.createObjectURL(new Blob([JSON.stringify(data,null,2)],{type:'application/json'}));const a=document.createElement('a');a.href=url;a.download='madar-content.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);feedback('تم تصدير نسخة من المحتوى.');
  });
  $('#importData')?.addEventListener('change',async event=>{
    const file=event.target.files[0];if(!file)return;
    try{if(file.size>1000000)throw Error('الملف كبير جدًا');const next=MadarData.validate(JSON.parse(await file.text()));if(confirm(`استيراد ${next.programs.length} من البرامج و${next.services.length} من الخدمات وبيانات التواصل؟ سيحل الملف محل المحتوى في قاعدة البيانات.`) && await save(next)){if(view==='settings')loadSettings();render();feedback('تم استيراد المحتوى بنجاح.');}}
    catch(e){feedback('تعذر الاستيراد: '+e.message,true);}finally{event.target.value='';}
  });
  navigate();
  feedback('جارٍ تحميل المحتوى…');
  MadarData.readAdmin().then(snapshot => {
    ({data, revision} = snapshot);
    navigate();
  }).catch(error => feedback(error.message, true));
})();
