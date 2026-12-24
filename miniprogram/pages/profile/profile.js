const api = require('../../utils/api');
const { ensureLogin, getUser, saveUser } = require('../../utils/auth');
const { showFail, showSuccess } = require('../../utils/toast');

const DEFAULT_NICKNAME = '云朵旅人';

function asUser(value = {}) {
  return {
    ...value,
    nickname: (value.nickname || '').trim() || DEFAULT_NICKNAME,
  };
}

Page({
  data: {
    loading: true,
    saving: false,
    uploadingAvatar: false,
    avatarFailed: false,
    avatar: '',
    nickname: DEFAULT_NICKNAME,
    originalNickname: DEFAULT_NICKNAME,
    nicknameChanged: false,
  },

  async onLoad() {
    const cached = asUser(getUser());
    // 仅清理旧版缓存的默认编号，服务器返回的自定义昵称原样展示。
    if (cached.nickname === DEFAULT_NICKNAME + String(cached.id || 0).padStart(6, '0')) {
      cached.nickname = DEFAULT_NICKNAME;
    }
    this.applyUser(cached);

    try {
      await ensureLogin();
      const response = await api.getProfile();
      this.applyUser(response.data || {});
    } catch {
      if (!cached.id) showFail('资料加载失败，请检查网络后重试');
    } finally {
      this.setData({ loading: false });
    }
  },

  applyUser(user) {
    const normalized = asUser(user);
    saveUser(normalized);
    const app = getApp();
    if (app?.globalData) app.globalData.user = normalized;
    this.setData({
      avatar: normalized.avatar || '',
      avatarFailed: false,
      nickname: normalized.nickname,
      originalNickname: normalized.nickname,
      nicknameChanged: false,
    });
  },

  onNicknameInput(event) {
    const nickname = event.detail.value || '';
    this.setData({
      nickname,
      nicknameChanged: nickname.trim() !== this.data.originalNickname,
    });
  },

  async onChooseAvatar(event) {
    const filePath = event.detail?.avatarUrl;
    if (!filePath || this.data.uploadingAvatar) return;

    this.setData({ uploadingAvatar: true, avatarFailed: false });
    const draftNickname = this.data.nickname;
    const hasNicknameDraft = this.data.nicknameChanged;
    try {
      const response = await api.uploadAvatar(filePath);
      this.applyUser(response.data || {});
      if (hasNicknameDraft) {
        this.setData({
          nickname: draftNickname,
          nicknameChanged: draftNickname.trim() !== this.data.originalNickname,
        });
      }
      showSuccess('头像已更新');
    } catch (error) {
      showFail(error?.message || '头像上传失败，请重试');
    } finally {
      this.setData({ uploadingAvatar: false });
    }
  },

  onAvatarError() {
    this.setData({ avatarFailed: true });
  },

  async saveNickname() {
    if (this.data.saving || !this.data.nicknameChanged) return;
    const nickname = this.data.nickname.trim();
    if (!nickname) {
      showFail('昵称不能为空');
      return;
    }

    this.setData({ saving: true });
    try {
      const response = await api.updateProfile(nickname);
      this.applyUser(response.data || { ...getUser(), nickname });
      showSuccess('昵称已保存');
      wx.hideKeyboard();
    } catch (error) {
      showFail(error?.message || '保存失败，请重试');
    } finally {
      this.setData({ saving: false });
    }
  },
});
