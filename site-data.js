/* Content validation and the browser API client. */
(() => {
  const base = new URL('.', document.currentScript.src);

  function validate(data) {
    if (!data || !data.settings || !['email','instagram','address','whatsapp'].every(k => typeof data.settings[k] === 'string' && data.settings[k].length <= 500)) throw Error('ملف البيانات غير صالح');
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.settings.email) || !/^[a-zA-Z0-9._]{1,30}$/.test(data.settings.instagram) || !/^(?:[1-9]\d{6,14})?$/.test(data.settings.whatsapp)) throw Error('تحقق من البريد واسم إنستغرام ورقم واتساب');
    for (const type of ['programs','services']) {
      if (!Array.isArray(data[type]) || data[type].length > 200) throw Error('قائمة المحتوى غير صالحة');
      const ids = new Set();
      for (const item of data[type]) {
        if (!item || !['id','title','category','description'].every(k => typeof item[k] === 'string' && item[k].length <= 2000) || !item.id || !item.title.trim() || !item.description.trim() || typeof item.published !== 'boolean' || ids.has(item.id)) throw Error('بيانات العنصر غير صالحة');
        ids.add(item.id);
      }
    }
    return data;
  }
  async function request(path, options) {
    let response;
    try {
      response = await fetch(new URL(path, base), options);
    } catch {
      throw new Error('تعذّر الاتصال بخادم PHP. افتح المشروع عبر Apache وحاول مجددًا.');
    }
    if (!response.ok) {
      const error = await response.json().catch(() => ({}));
      throw new Error(error.message || 'تعذّر الاتصال بخادم المحتوى.');
    }
    return response.json().catch(() => {
      throw new Error('لم يصل رد صالح من PHP. افتح المشروع من عنوان Apache.');
    });
  }

  let publicContent;
  window.MadarData = {
    validate,
    readPublic() {
      publicContent ??= request('content.php').catch(error => {
        publicContent = undefined;
        throw error;
      });
      return publicContent;
    },
    readAdmin: () => request('dashboard/content.php'),
    save(data, revision) {
      return request('dashboard/content.php', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
        },
        body: JSON.stringify({data: validate(data), revision})
      });
    }
  };
})();
