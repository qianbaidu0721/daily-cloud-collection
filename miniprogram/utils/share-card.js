const { showSuccess, showFail, showInfo } = require('./toast');

/**
 * 下载卡片图片到本地临时路径
 * @param {string} url
 */
function downloadCard(url) {
  return new Promise((resolve, reject) => {
    wx.downloadFile({
      url,
      success: (res) => {
        if (res.statusCode === 200 && res.tempFilePath) {
          resolve(res.tempFilePath);
          return;
        }
        reject(new Error(`download ${res.statusCode}`));
      },
      fail: reject,
    });
  });
}

/**
 * 保存卡片到相册
 * @param {string} cardUrl
 */
async function saveCardToAlbum(cardUrl) {
  try {
    const tempPath = await downloadCard(cardUrl);
    await new Promise((resolve, reject) => {
      wx.saveImageToPhotosAlbum({
        filePath: tempPath,
        success: resolve,
        fail: reject,
      });
    });
    showSuccess('已保存到相册 ✨');
    return true;
  } catch (err) {
    const msg = err?.errMsg || '';
    if (msg.includes('auth deny') || msg.includes('authorize')) {
      showInfo('需要相册权限才能保存哦');
      wx.openSetting({});
    } else {
      showFail('保存失败，再试一次~');
    }
    return false;
  }
}

module.exports = {
  saveCardToAlbum,
};
