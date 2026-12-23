const { loadFeatures } = require('./features');

/**
 * 同步自定义 tabBar 选中态与可见项
 * @param {WechatMiniprogram.Page.Instance} page
 * @param {string} pagePath 如 /pages/index/index
 */
async function syncTabBar(page, pagePath) {
  await loadFeatures();
  if (typeof page.getTabBar !== 'function') return;
  const tabBar = page.getTabBar();
  if (!tabBar) return;
  if (typeof tabBar.refreshTabs === 'function') {
    await tabBar.refreshTabs();
  }
  if (typeof tabBar.setSelectedByPath === 'function') {
    tabBar.setSelectedByPath(pagePath);
  }
}

/**
 * 广场关闭时，从广场页跳回首页
 */
async function guardPlazaPage() {
  const features = await loadFeatures();
  if (features.plaza_enabled) return true;
  wx.switchTab({ url: '/pages/index/index' });
  return false;
}

async function syncSocialFeatures(page) {
  const features = await loadFeatures();
  page.setData({
    socialEnabled: features.public_share_enabled,
    shareCardEnabled: features.share_card_enabled,
  });
}

module.exports = {
  syncTabBar,
  guardPlazaPage,
  syncSocialFeatures,
};
