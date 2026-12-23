const { get, post, patch, uploadCloud, uploadFile } = require('./request');

/**
 * 查询今日是否已收集
 */
function getTodayStatus(options = {}) {
  return get('/clouds/today', {}, options);
}

/**
 * 云朵列表（分页）
 * @param {number} page
 */
function getCloudList(page = 1, options = {}) {
  return get('/clouds', { page }, options);
}

/**
 * 云朵详情
 * @param {number} id
 */
function getCloudDetail(id, options = {}) {
  return get(`/clouds/${id}`, {}, options);
}

/**
 * 上传云朵
 * @param {object} [options] - 传给 uploadCloud 的选项
 */
function uploadCloudImage(filePath, formData, options = {}) {
  return uploadCloud(filePath, formData, options);
}

/**
 * 识别云型（百炼视觉模型）
 * @param {string} filePath
 * @param {object} [options]
 */
function classifyCloudImage(filePath, options = {}) {
  return uploadFile('/clouds/classify', filePath, {}, {
    loading: false,
    silent: true,
    ...options,
  });
}

/**
 * 拉取全部云朵（用于日历标记，自动翻页）
 */
async function getAllClouds() {
  const all = [];
  let page = 1;
  let lastPage = 1;

  do {
    const res = await getCloudList(page);
    const items = res.data?.items || [];
    all.push(...items);
    lastPage = res.data?.pagination?.last_page || 1;
    page += 1;
  } while (page <= lastPage);

  return all;
}

/**
 * 获取月度日历数据
 * @param {number} year
 * @param {number} month
 */
function getCloudCalendar(year, month, options = {}) {
  return get('/clouds/calendar', { year, month }, options);
}

/**
 * 获取云类型列表
 */
function getCloudTypes() {
  return get('/cloud-types', {}, { loading: false });
}

/**
 * 逆解析经纬度为城市名（服务端调用高德）
 * @param {number} lat
 * @param {number} lng
 */
function resolveLocation(lat, lng) {
  return get('/location/reverse', { lat, lng }, { loading: false });
}

/**
 * 广场：共享云朵列表
 * @param {number} page
 */
function getPublicCloudList(page = 1, mood = 0) {
  return get('/clouds/public', mood ? { page, mood } : { page });
}

/**
 * 广场：共享云朵详情
 * @param {number} id
 */
function getPublicCloudDetail(id) {
  return get(`/clouds/public/${id}`, {}, { silent: true });
}

/**
 * 切换单条云朵共享状态
 * @param {number} id
 * @param {boolean} isPublic
 */
function updateCloudVisibility(id, isPublic, publicFields) {
  const data = { is_public: isPublic };
  if (isPublic && publicFields) {
    data.public_caption = publicFields.caption;
    data.public_mood = publicFields.mood || null;
  }
  return post(`/clouds/${id}/visibility`, data, publicFields ? { silent: true } : { loading: true });
}

/**
 * 一键共享全部私有云朵
 */
function batchShareClouds() {
  return post('/clouds/batch-share', { scope: 'all' }, { loading: true });
}

/**
 * 生成云朵分享卡片
 * @param {number} cloudId
 * @param {boolean} [force=false]
 */
function generateCloudCard(cloudId, force = false) {
  return post('/clouds/card', { cloud_id: cloudId, force: force ? 1 : 0 }, { silent: true });
}

/**
 * 小程序功能配置（开关）
 */
function getAppConfig() {
  return get('/config', {}, { auth: false, loading: false });
}

function getProfile() {
  return get('/profile', {}, { silent: true });
}

function updateProfile(nickname) {
  return patch('/profile', { nickname }, { silent: true });
}

function uploadAvatar(filePath) {
  return uploadFile('/profile/avatar', filePath, {}, {
    name: 'avatar',
    loadingTitle: '正在保存头像...',
    silent: true,
  });
}

module.exports = {
  getTodayStatus,
  getCloudList,
  getCloudDetail,
  uploadCloudImage,
  classifyCloudImage,
  getAllClouds,
  getCloudCalendar,
  resolveLocation,
  getCloudTypes,
  getPublicCloudList,
  getPublicCloudDetail,
  updateCloudVisibility,
  batchShareClouds,
  generateCloudCard,
  getAppConfig,
  getProfile,
  updateProfile,
  uploadAvatar,
};
