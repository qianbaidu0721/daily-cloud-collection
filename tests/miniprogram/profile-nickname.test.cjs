const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

function profile(cached, remote) {
  let page;
  const deps = {
    auth: { getUser: () => cached, ensureLogin: async () => {}, saveUser() {} },
    api: { getProfile: async () => ({ data: remote }) },
  };
  const filename = path.join(__dirname, '../../miniprogram/pages/profile/profile.js');
  vm.runInNewContext(fs.readFileSync(filename, 'utf8'), {
    require: name => deps[path.posix.basename(name)] || {},
    Page: definition => { page = definition; },
    getApp: () => ({ globalData: {} }),
  }, { filename });
  page.setData = delta => Object.assign(page.data, delta);
  return page;
}

test('profile drops the old cached default before the request completes', async () => {
  const page = profile({ id: 12, nickname: '云朵旅人000012' }, { id: 12, nickname: '晚霞2026' });
  assert.equal(page.data.nickname, '云朵旅人');
  const loading = page.onLoad();
  assert.equal(page.data.nickname, '云朵旅人');
  await loading;
  assert.equal(page.data.nickname, '晚霞2026');
  assert.equal(page.data.nicknameChanged, false);
});

test('profile keeps a custom numeric suffix and falls back to the plain name for empty data', async () => {
  const page = profile({ id: 12, nickname: '云朵旅人123456' }, { id: 12, nickname: null });
  const loading = page.onLoad();
  assert.equal(page.data.nickname, '云朵旅人123456');
  await loading;
  assert.equal(page.data.nickname, '云朵旅人');
  assert.equal(page.data.originalNickname, '云朵旅人');
});
