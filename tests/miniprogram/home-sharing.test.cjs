const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const root = path.join(__dirname, '../../miniprogram');

test('home photo card loads immediately instead of waiting for lazy load', () => {
  const markup = fs.readFileSync(path.join(root, 'pages/index/index.wxml'), 'utf8');
  assert.match(markup, /<cloud-card[\s\S]*?layout="large"[\s\S]*?lazyLoad="{{false}}"/);
});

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

function assertSquareFrame(styles, selector) {
  const rule = styles.split(selector + ' {')[1]?.split('}')[0];
  assert.ok(rule, selector);
  const width = rule.match(/\bwidth:\s*(\d+rpx)/)?.[1];
  assert.ok(width);
  assert.equal(rule.match(/\bheight:\s*(\d+rpx)/)?.[1], width);
  return rule;
}

test('home profile entry shows only an avatar at the right of the date row', () => {
  const template = fs.readFileSync(path.join(root, 'pages/index/index.wxml'), 'utf8');
  const styles = fs.readFileSync(path.join(root, 'pages/index/index.wxss'), 'utf8');
  assert.match(template, /class="date-row">\s*<text class="date-text">{{dateHeader}}<\/text>\s*<view class="profile-entry"[^>]*bindtap="openProfile"/);
  assert.doesNotMatch(template, /profileNickname|profile-entry__name/);
  assert.match(styles, /\.date-row\s*\{[^}]*justify-content:\s*space-between/);
  assert.match(assertSquareFrame(styles, '.profile-entry'), /border-radius:\s*50%/);
});

test('profile avatar and fallback are sized independently of the WeChat picker button', () => {
  const template = fs.readFileSync(path.join(root, 'pages/profile/profile.wxml'), 'utf8');
  const styles = fs.readFileSync(path.join(root, 'pages/profile/profile.wxss'), 'utf8');
  assert.match(template, /class="avatar-picker-wrap">\s*<image[^>]*class="profile-avatar"[^>]*mode="aspectFill"/);
  assert.match(template, /<button[^>]*open-type="chooseAvatar"[^>]*bindchooseavatar="onChooseAvatar"[^>]*>\s*<\/button>/);
  assertSquareFrame(styles, '.avatar-picker-wrap');
  assert.match(styles, /\.profile-avatar\s*\{[^}]*width:\s*100%[^}]*height:\s*100%[^}]*border-radius:\s*50%/);
});
