const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

function evaluate(relativePath, requireModule, globals = {}) {
  const file = path.join(__dirname, '../../miniprogram', relativePath);
  const module = { exports: {} };
  vm.runInNewContext(fs.readFileSync(file, 'utf8'), {
    module,
    require: requireModule,
    console: { warn() {} },
    ...globals,
  }, { filename: file });
  return module.exports;
}

function mockConfig(get) {
  return evaluate('utils/features.js', () => ({ get }));
}

const payload = {
  social_enabled: true,
  plaza_enabled: true,
  public_share_enabled: true,
  share_card_enabled: true,
};

test('a failed refresh disables features and simultaneous callers share a request', async () => {
  let requests = 0;
  const features = mockConfig(async () => {
    if (++requests === 2) throw new Error('network unavailable');
    return { data: { features: payload } };
  });

  assert.equal(features.isShareCardEnabled(), false);
  const pending = features.loadFeatures(true);
  assert.equal(features.loadFeatures(), pending);
  await pending;
  assert.equal(features.isPlazaEnabled(), true);
  assert.equal(features.isPublicShareEnabled(), true);
  assert.equal(features.isShareCardEnabled(), true);

  await features.loadFeatures(true);
  assert.equal(requests, 2);
  assert.equal(features.isPlazaEnabled(), false);
  assert.equal(features.isPublicShareEnabled(), false);
  assert.equal(features.isShareCardEnabled(), false);
});

test('turning off the master switch removes the plaza tab and rejects a direct visit', async () => {
  const features = mockConfig(async () => ({ data: { features: { ...payload, social_enabled: false } } }));
  let definition;
  evaluate('custom-tab-bar/index.js', () => features, { Component: component => { definition = component; } });
  const tabBar = { ...definition, setData(delta) { Object.assign(this.data, delta); } };
  assert.equal(tabBar.data.list.length, 3);
  await definition.methods.refreshTabs.call(tabBar);
  assert.equal(tabBar.data.list.length, 3);

  let redirect;
  const { guardPlazaPage } = evaluate('utils/tabbar.js', () => features, {
    wx: { switchTab: ({ url }) => { redirect = url; } },
  });
  assert.equal(await guardPlazaPage(), false);
  assert.equal(redirect, '/pages/index/index');
});

test('a direct share-card visit checks the feature before loading any record', async () => {
  const features = mockConfig(async () => ({ data: { features: { ...payload, share_card_enabled: false } } }));
  let calls = 0;
  let definition;
  const api = {
    getCloudDetail() { ++calls; },
    generateCloudCard() { ++calls; },
  };
  const deps = {
    '../../utils/api': api,
    '../../utils/features': features,
    '../../utils/util': { getNavLayout: () => ({}) },
    '../../utils/auth': { ensureLogin: async () => {} },
  };
  evaluate('pages/share-card/share-card.js', name => deps[name] || {}, { Page: page => { definition = page; } });
  const page = { ...definition, setData(delta) { Object.assign(this.data, delta); } };
  page.onLoad({ cloud_id: '1' });
  await page.onShow();
  await page.generateCard();
  assert.equal(page.data.featureChecked, true);
  assert.equal(page.data.shareCardEnabled, false);
  assert.equal(calls, 0);
});
