(() => {
  function apply(data){
    const node=(tag,className,text)=>{const el=document.createElement(tag);if(className)el.className=className;if(text!==undefined)el.textContent=text;return el;};
    const programs=document.querySelector('.program-list');programs.replaceChildren();
    data.programs.filter(item=>item.published).forEach((item,i)=>{
      const row=node('article','program-row'),info=node('div','program-info');
      info.append(node('span','',item.category),node('h3','',item.title),node('p','',item.description));
      const link=node('a','program-link','اعرف المزيد ←');link.href='#contact';row.append(node('div','program-symbol',String(i+1).padStart(2,'0')),info,link);programs.append(row);
    });
    const services=document.querySelector('.services-section .row');services.replaceChildren();
    data.services.filter(item=>item.published).forEach((item,i)=>{
      const col=node('div','col-md-6 col-lg-3'),card=node('article','service-card'),link=node('a','','اعرف المزيد ←');link.href='#contact';
      card.append(node('span','service-icon',item.category),node('span','card-index',String(i+1).padStart(2,'0')),node('h3','',item.title),node('p','',item.description),link);col.append(card);services.append(col);
    });
    const featured = data.programs.slice(0, 3);
    const track = document.querySelector('#spotlightTrack');
    featured.forEach((item, index) => {
      const slide = node('article', 'spotlight-slide');
      const count = `${String(index + 1).padStart(2, '0')} / ${String(featured.length).padStart(2, '0')}`;
      const link = node('a', '', 'اكتشف البرنامج ↗');
      link.href = '#programs';
      slide.append(node('span', 'slide-count', count), node('small', '', item.category),
        node('h3', '', item.title), node('p', '', item.description), link);
      track.append(slide);
    });
    document.querySelector('#spotlight').hidden = !featured.length;

    const settings = data.settings;
    document.querySelectorAll('[data-contact="email"]').forEach(link => {
      link.href = 'mailto:' + settings.email;
      (link.querySelector('strong') || link).textContent = settings.email;
    });
    document.querySelectorAll('[data-contact="instagram"]').forEach(link => {
      link.href = 'https://www.instagram.com/' + encodeURIComponent(settings.instagram);
      const label = link.querySelector('strong');
      if (label) label.textContent = '@' + settings.instagram;
    });
    document.querySelectorAll('[data-contact="address"]').forEach(label => {
      label.textContent = settings.address;
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    MadarData.readPublic().then(apply).catch(() => {
      document.querySelector('.program-list').textContent = 'تعذّر تحميل البرامج حاليًا.';
      document.querySelector('.services-section .row').textContent = 'تعذّر تحميل الخدمات حاليًا.';
    });
  });
})();
