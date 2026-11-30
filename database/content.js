const {createHash} = require('node:crypto');
const {readFile} = require('node:fs/promises');
const path = require('node:path');
const mysql = require('mysql2/promise');
const {defaults} = require('../site-data');

const kinds = ['programs', 'services'];

async function connect() {
  const host = process.env.MADAR_MYSQL_HOST || '127.0.0.1';
  const caPath = process.env.MADAR_MYSQL_SSL_CA;
  const keyPath = process.env.MADAR_MYSQL_SERVER_PUBLIC_KEY;
  if (!caPath && !['localhost', '127.0.0.1', '::1'].includes(host)) {
    throw new Error('Set MADAR_MYSQL_SSL_CA for a remote database.');
  }
  const user = process.env.MADAR_MYSQL_USER;
  const password = process.env.MADAR_MYSQL_PASSWORD;
  if (!user || !password) throw new Error('Set MADAR_MYSQL_USER and MADAR_MYSQL_PASSWORD.');
  const pool = mysql.createPool({
    host, user, password,
    port: Number(process.env.MADAR_MYSQL_PORT || 3306),
    database: process.env.MADAR_MYSQL_DATABASE || 'madar',
    charset: 'utf8mb4',
    serverPublicKey: keyPath ? await readFile(keyPath) : undefined,
    ssl: caPath ? {ca: await readFile(caPath), rejectUnauthorized: true, verifyIdentity: true} : undefined
  });

  async function transaction(work) {
    const connection = await pool.getConnection();
    try {
      await connection.query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
      await connection.beginTransaction();
      const result = await work(connection);
      await connection.commit();
      return result;
    } catch (error) {
      await connection.rollback();
      throw error;
    } finally {
      connection.release();
    }
  }

  async function read(connection, publishedOnly = false) {
    const [rows] = await connection.execute(
      `SELECT kind, id, title, category, description, published
       FROM content ${publishedOnly ? 'WHERE published = 1' : ''}
       ORDER BY kind, position, id_hash`
    );
    const [[settings]] = await connection.execute(
      'SELECT email, instagram, address, whatsapp FROM contact_settings WHERE id = 1'
    );
    const content = {programs: [], services: [], settings};
    for (const {kind, published, ...item} of rows) {
      content[kind].push({...item, published: Boolean(published)});
    }
    return content;
  }

  async function replace(connection, data) {
    await connection.execute('DELETE FROM content');
    for (const kind of kinds) {
      const values = data[kind].map((item, position) => [
        kind, item.id, item.title, item.category, item.description, Number(item.published), position
      ]);
      if (values.length) {
        const placeholders = values.map(() => '(?, ?, ?, ?, ?, ?, ?)').join(', ');
        await connection.execute(
          `INSERT INTO content (kind, id, title, category, description, published, position) VALUES ${placeholders}`,
          values.flat()
        );
      }
    }
    const {email, instagram, address, whatsapp} = data.settings;
    await connection.execute(
      `INSERT INTO contact_settings (id, email, instagram, address, whatsapp) VALUES (1, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE email = ?, instagram = ?, address = ?, whatsapp = ?`,
      [email, instagram, address, whatsapp, email, instagram, address, whatsapp]
    );
  }

  function snapshot(data) {
    const revision = createHash('sha256').update(JSON.stringify(data)).digest('hex');
    return {data, revision};
  }

  try {
    const schema = await readFile(path.join(__dirname, 'schema.sql'), 'utf8');
    for (const statement of schema.split(';').map(s => s.trim()).filter(Boolean)) {
      await pool.query(statement);
    }
    await transaction(async connection => {
      await connection.execute(
        'INSERT INTO madar_schema (id, version) VALUES (1, 0) ON DUPLICATE KEY UPDATE version = version'
      );
      const [[{version}]] = await connection.execute('SELECT version FROM madar_schema WHERE id = 1 FOR UPDATE');
      if (version === 1) return;
      if (version !== 0) throw new Error(`Unsupported database schema version: ${version}`);
      await replace(connection, defaults);
      await connection.execute('UPDATE madar_schema SET version = 1 WHERE id = 1');
    });
  } catch (error) {
    await pool.end();
    throw error;
  }

  return {
    readPublic: () => transaction(connection => read(connection, true)),
    readAdmin: () => transaction(async connection => snapshot(await read(connection))),
    save: (data, revision) => transaction(async connection => {
      await connection.execute('SELECT version FROM madar_schema WHERE id = 1 FOR UPDATE');
      if (snapshot(await read(connection)).revision !== revision) return null;
      await replace(connection, data);
      return snapshot(await read(connection));
    })
  };
}

module.exports = {connect};
