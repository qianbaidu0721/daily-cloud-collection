const TOKEN_KEY = 'token';
const USER_KEY = 'user';

function getToken() {
  return wx.getStorageSync(TOKEN_KEY) || '';
}

function saveAuth(token, user) {
  wx.setStorageSync(TOKEN_KEY, token);
  saveUser(user);
}

function getUser() {
  return wx.getStorageSync(USER_KEY) || {};
}

function saveUser(user) {
  wx.setStorageSync(USER_KEY, user || {});
}

function clearAuth() {
  wx.removeStorageSync(TOKEN_KEY);
  wx.removeStorageSync(USER_KEY);
}

module.exports = {
  getToken,
  getUser,
  saveAuth,
  saveUser,
  clearAuth,
};
