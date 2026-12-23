const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const root = path.join(__dirname, '../../miniprogram');

function boot(scene, fileSystem) {
  const calls = [];
  let app;
  let page;
  const deps = {
    auth: { ensureLogin() { calls.push('login'); }, getUser() { return {}; } },
    features: { loadFeatures() { calls.push('features'); } },
    util: { getNavLayout() { calls.push('layout'); return {}; } },
    tabbar: {
      syncTabBar() { calls.push('tabbar'); },
      syncSocialFeatures() { calls.push('social'); },
    },
  };
  const context = vm.createContext({
    require(name) { return deps[path.posix.basename(name)] || {}; },
    App(definition) { app = definition; },
    Page(definition) { page = definition; },
    getApp() { return app; },
    console: { warn() {} },
    wx: {
      env: { USER_DATA_PATH: 'wxfile://usr' },
      getFileSystemManager() { return fileSystem; },
      showShareMenu({ menus }) { calls.push(...menus); },
    },
  });
  for (const file of ['app.js', 'pages/index/index.js']) {
    const source = fs.readFileSync(path.join(root, file), 'utf8');
    vm.runInContext(`(function () {\n${source}\n})()`, context, { filename: file });
  }
  page.setData = delta => Object.assign(page.data, delta);
  page.initPage = () => calls.push('today');
  app.onLaunch({ scene });
  app.onShow({ scene });
  page.onLoad();
  page.onShow();
  return { calls, page };
}

test('home enables both share menus and shares the app without private record details', () => {
  const { calls, page } = boot(1001);
  assert.deepEqual(calls, ['login', 'features', 'layout', 'shareAppMessage', 'shareTimeline', 'tabbar', 'social', 'today']);
  page.data.todayCloud = { id: 42, image_url: 'https://example.com/private.jpg', note: 'private' };
  const appMessage = JSON.parse(JSON.stringify(page.onShareAppMessage()));
  const timeline = JSON.parse(JSON.stringify(page.onShareTimeline()));
  assert.deepEqual(appMessage, {
    title: '云屿集｜每天收集一朵云',
    path: '/pages/index/index',
    imageUrl: '/assets/share/app-message.jpg',
  });
  assert.deepEqual(timeline, { title: appMessage.title, query: '', imageUrl: '/assets/share/timeline.jpg' });
  const projectConfigs = ['project.config.json', 'project.config.example.json'].map(file =>
    JSON.parse(fs.readFileSync(path.join(root, file), 'utf8')));
  for (const { imageUrl } of [appMessage, timeline]) {
    const image = fs.readFileSync(path.join(root, imageUrl));
    assert.equal(image.readUInt16BE(), 0xffd8);
    for (const config of projectConfigs) {
      assert.ok(config.packOptions.include.some(({ type, value }) =>
        type === 'folder' && imageUrl.startsWith(`/${value}/`)), `${imageUrl} must be included in the WeChat package`);
    }
  }
});

test('native sharing receives local copies of both packaged covers', () => {
  const localFiles = new Map();
  const { page } = boot(1001, {
    readFileSync(packagePath) { return fs.readFileSync(path.join(root, packagePath)); },
    writeFileSync(localPath, data) { localFiles.set(localPath, data); },
  });
  const appMessage = page.onShareAppMessage();
  const timeline = page.onShareTimeline();
  assert.equal(appMessage.imageUrl, 'wxfile://usr/yunyujishare-app-message.jpg');
  assert.equal(timeline.imageUrl, 'wxfile://usr/yunyujishare-timeline.jpg');
  assert.deepEqual(localFiles.get(appMessage.imageUrl), fs.readFileSync(path.join(root, 'assets/share/app-message.jpg')));
  assert.deepEqual(localFiles.get(timeline.imageUrl), fs.readFileSync(path.join(root, 'assets/share/timeline.jpg')));
});

test('Moments single-page mode skips login, requests and share menu setup', () => {
  const { calls, page } = boot(1154);
  page.onPullDownRefresh();
  assert.equal(page.data.timelinePreview, true);
  assert.deepEqual(calls, []);
});

test('home profile entry shows only a circular avatar before the page title', () => {
  const template = fs.readFileSync(path.join(root, 'pages/index/index.wxml'), 'utf8');
  const styles = fs.readFileSync(path.join(root, 'pages/index/index.wxss'), 'utf8');
  const entry = template.match(/class="header-identity"([\s\S]*?)<\/view>\s*<text class="page-title">/);
  assert.ok(entry, 'profile avatar should be in the top-left identity row');
  assert.match(entry[1], /class="profile-entry"/);
  assert.doesNotMatch(entry[1], /profileNickname|profile-entry__name/);
  assert.match(styles, /\.profile-entry[^\n]*width:\s*70rpx[^\n]*height:\s*70rpx[^\n]*border-radius:\s*50%/);
});
