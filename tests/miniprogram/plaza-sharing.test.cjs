const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const test = require('node:test');
const constants = require('../../miniprogram/utils/constants');
const util = require('../../miniprogram/utils/util');
const visibility = require('../../miniprogram/utils/visibility');

function load(name, api, enabled = true) {
  let page;
  const modules = {
    api, constants, util, visibility,
    auth: { ensureLogin: async () => {} },
    features: { isPublicShareEnabled: () => enabled, isPlazaEnabled: () => enabled },
    toast: { MSG: {}, showInfo() {}, showSuccess() {} },
  };
  const file = path.resolve(__dirname, '../../miniprogram/pages', name, name + '.js');
  vm.runInNewContext(fs.readFileSync(file, 'utf8'), {
    Page: definition => { page = definition; },
    require: key => modules[path.basename(key)] || {},
    setTimeout() {},
    console,
  });
  page.setData = delta => Object.assign(page.data, delta);
  return page;
}

const cloud = { id: 7, mood: 3, note: '私人备注', collect_date: '2026-07-14' };

test('collection share needs confirmation, keeps draft on failure, and never copies a note', async () => {
  const calls = [];
  const page = load('list', {
    async updateCloudVisibility(id, isPublic, fields) {
      calls.push({ id, isPublic, fields });
      if (calls.length === 1) throw Error('简介未通过审核');
      return { data: { ...cloud, is_public: isPublic, public_caption: fields?.caption, public_mood: fields?.mood } };
    },
  });
  page.setData({ choosingShare: true, items: [page.enrichItem(cloud)] });
  page.onCardTap({ detail: { id: cloud.id } });
  assert.equal(page.data.publicDraft.caption, '');
  assert.equal(calls.length, 0);
  page.onPublicChange({ detail: { caption: '  云海  ' } });
  page.onPublicChange({ detail: { mood: 4 } });
  await page.savePublic();
  assert.equal(page.data.publicDraft.caption, '  云海  ');
  assert.equal(page.data.publicError, '简介未通过审核');
  assert.equal(page.data.detailCloud.is_public, false);
  await page.savePublic();
  assert.equal(calls[1].fields.caption, '云海');
  assert.equal(calls[1].fields.mood, 4);
  assert.equal(page.data.items[0].publicMoodLabel, '开心');
  assert.equal(page.data.items[0].moodLabel, '平静');
  page.editPublic();
  assert.equal(page.data.publicDraft.caption, '云海');
  page.cancelPublic();
  await page.makePrivate();
  assert.equal(calls[2].fields, null);
  assert.equal(page.data.items[0].is_public, false);
});

test('public fields are only uploaded when the user and server allow sharing', async () => {
  for (const [isPublic, enabled] of [[false, true], [true, false], [true, true]]) {
    let saved;
    const upload = load('upload', { uploadCloudImage: async (image, form) => { saved = form; } }, enabled);
    upload.data.form.note = cloud.note;
    upload.setData({ canSubmit: true, tempImagePath: 'image.jpg', isPublic, publicDraft: { caption: ' 落日 ', mood: 5 } });
    await upload.submitUpload();
    assert.equal(saved.note, cloud.note);
    assert.equal(saved.is_public, isPublic && enabled ? '1' : '0');
    assert.equal(saved.public_caption, isPublic && enabled ? '落日' : undefined);
    assert.equal(saved.public_mood, isPublic && enabled ? '5' : undefined);
  }
});

test('a late response cannot overwrite a new mood filter, and pagination retains the mood', async () => {
  let resolveFirst;
  const calls = [];
  const plaza = load('plaza', {
    getPublicCloudList: (page, mood) => {
      calls.push([page, mood]);
      if (!mood) return new Promise(resolve => { resolveFirst = resolve; });
      return { data: { items: [{ ...cloud, id: page, mood, public_caption: '云海' }], pagination: { current_page: page, last_page: 2, total: 2 } } };
    },
  });
  assert.equal(plaza.enrichItem(cloud).caption, '');
  const first = plaza.resetAndLoad();
  await new Promise(resolve => setImmediate(resolve));
  plaza.selectMood({ currentTarget: { dataset: { mood: 4 } } });
  await new Promise(resolve => setImmediate(resolve));
  resolveFirst({ data: { items: [cloud] } });
  await first;
  assert.equal(plaza.data.items[0].moodLabel, '开心');
  assert.equal(plaza.data.items[0].caption, '云海');
  await plaza.loadList(2, true);
  assert.equal(plaza.data.items.length, 2);
  assert.deepEqual(calls, [[1, 0], [1, 4], [2, 4]]);
});

test('closing a post while its detail loads keeps the panel closed', async () => {
  let done;
  const plaza = load('plaza', { getPublicCloudDetail: () => new Promise(resolve => { done = resolve; }) });
  plaza.setData({ items: [cloud] });
  const result = plaza.onCardTap({ currentTarget: { dataset: { id: cloud.id } } });
  plaza.closeDetail();
  done({ data: cloud });
  await result;
  assert.equal(plaza.data.detailCloud, null);
});
