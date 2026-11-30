const {createHash, timingSafeEqual} = require('node:crypto');
const {readFile} = require('node:fs/promises');
const {createServer} = require('node:http');
const path = require('node:path');
const {connect} = require('./database/content');
const {validate} = require('./site-data');

const host = process.env.MADAR_HOST || '127.0.0.1';
const port = Number(process.env.PORT || 8000);
const origin = new URL(process.env.MADAR_ORIGIN || `http://localhost:${port}`).origin;
const localOrigin = `http://127.0.0.1:${port}`;
const password = process.env.MADAR_ADMIN_PASSWORD;
const username = process.env.MADAR_ADMIN_USER || 'admin';
const hash = value => createHash('sha256').update(value).digest();
const assets = new Map([
  ['/', ['index.html', 'text/html']],
  ['/index.html', ['index.html', 'text/html']],
  ['/dashboard/admin.html', ['dashboard/admin.html', 'text/html']],
  ['/dashboard/admin.css', ['dashboard/admin.css', 'text/css']],
  ['/dashboard/admin.js', ['dashboard/admin.js', 'text/javascript']],
  ['/style.css', ['style.css', 'text/css']],
  ['/brand.css', ['brand.css', 'text/css']],
  ['/main.js', ['main.js', 'text/javascript']],
  ['/theme.js', ['theme.js', 'text/javascript']],
  ['/site-data.js', ['site-data.js', 'text/javascript']],
  ['/site-content.js', ['site-content.js', 'text/javascript']],
  ['/Dahab-Arabic-Bold.otf', ['Dahab-Arabic-Bold.otf', 'font/otf']]
]);

function json(response, status, value) {
  response.writeHead(status, {'Content-Type': 'application/json; charset=utf-8'});
  response.end(JSON.stringify(value));
}

async function readJson(request) {
  const chunks = [];
  let size = 0;
  for await (const chunk of request.iterator({destroyOnReturn: false})) {
    size += chunk.length;
    if (size > 20 * 1024 * 1024) {
      request.resume();
      throw Object.assign(new Error('ملف المحتوى كبير جدًا.'), {status: 413});
    }
    chunks.push(chunk);
  }
  return JSON.parse(Buffer.concat(chunks).toString('utf8'));
}

async function start() {
  if (!password || password.length < 16 || username.includes(':')) {
    throw new Error('Set MADAR_ADMIN_PASSWORD to at least 16 characters and use an admin username without colons.');
  }
  const expected = hash('Basic ' + Buffer.from(`${username}:${password}`).toString('base64'));
  const database = await connect();
  createServer(async (request, response) => {
    response.setHeader('Cache-Control', 'no-store');
    response.setHeader('X-Content-Type-Options', 'nosniff');
    response.setHeader('X-Frame-Options', 'DENY');
    try {
      const pathname = new URL(request.url, 'http://localhost').pathname;
      const adminAPI = pathname === '/dashboard/api/content';
      const adminRoute = adminAPI || pathname.startsWith('/dashboard/');
      const auth = (request.headers.authorization || '').replace(/^Basic /i, 'Basic ');
      if (adminRoute && !timingSafeEqual(hash(auth), expected)) {
        response.setHeader('WWW-Authenticate', 'Basic realm="Madar administration", charset="UTF-8"');
        return json(response, 401, {message: 'سجّل الدخول إلى لوحة التحكم.'});
      }
      if (pathname === '/api/content' && request.method === 'GET') {
        return json(response, 200, await database.readPublic());
      }
      if (adminAPI && request.method === 'GET') {
        return json(response, 200, await database.readAdmin());
      }
      if (adminAPI && request.method === 'PUT') {
        const requestOrigin = request.headers.origin;
        if (requestOrigin && requestOrigin !== origin &&
            (process.env.MADAR_ORIGIN || requestOrigin !== localOrigin)) {
          return json(response, 403, {message: 'الطلب صادر من موقع آخر.'});
        }
        if (request.headers['content-type']?.split(';')[0].trim() !== 'application/json') {
          return json(response, 415, {message: 'صيغة الطلب المطلوبة هي JSON.'});
        }
        let data, revision;
        try {
          const body = await readJson(request);
          data = validate(body.data);
          revision = body.revision;
          if (typeof revision !== 'string' || !/^[a-f0-9]{64}$/.test(revision)) {
            throw new Error('أعد تحميل لوحة التحكم للمحاولة مجددًا.');
          }
        } catch (error) {
          return json(response, error.status || 400, {message: 'تعذّر قبول بيانات المحتوى.'});
        }
        const saved = await database.save(data, revision);
        if (!saved) {
          return json(response, 409, {message: 'تغيّر المحتوى منذ فتح الصفحة. أعد التحميل قبل الحفظ.'});
        }
        return json(response, 200, saved);
      }
      const asset = assets.get(pathname);
      if (asset && ['GET', 'HEAD'].includes(request.method)) {
        const [file, type] = asset;
        const body = await readFile(path.join(__dirname, file));
        response.writeHead(200, {'Content-Type': type === 'font/otf' ? type : `${type}; charset=utf-8`});
        return response.end(request.method === 'HEAD' ? undefined : body);
      }
      json(response, 404, {message: 'الصفحة غير موجودة.'});
    } catch (error) {
      console.error('Request failed:', error.code || error.name);
      json(response, 503, {message: 'خدمة المحتوى غير متاحة حاليًا.'});
    }
  }).listen(port, host, () => console.log(`Madar is listening on ${host}:${port}`));
}

start().catch(error => {
  console.error('Startup failed:', error.message);
  process.exitCode = 1;
});
