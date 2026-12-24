const api = require('../../utils/api');
const { ensureLogin } = require('../../utils/auth');
const { CLOUD_TYPES, MOODS } = require('../../utils/constants');
const { MSG, showSuccess, showInfo } = require('../../utils/toast');
const { formatDate, getNavLayout } = require('../../utils/util');
const { isPublicShareEnabled, loadFeatures } = require('../../utils/features');

Page({
  data: {
    statusBarHeight: 20,
    navBarHeight: 64,
    tempImagePath: '',
    moods: MOODS,
    cloudTypes: [],
    cloudTypesLoading: true,
    form: {
      mood: 3,
      mood_label: '平静',
      cloud_type: '',
      note: '',
      location_lat: '',
      location_lng: '',
      location_name: '',
    },
    noteLength: 0,
    noteFocus: false,
    locationDisplay: '正在获取位置...',
    locationLoading: true,
    locationFailed: false,
    canSubmit: false,
    submitting: false,
    submitError: '',
    isPublic: false,
    publicDraft: { caption: '', mood: 0 },
    socialEnabled: false,
    showUploadProgress: false,
    uploadProgress: 0,
    uploadPhase: 'prepare',
    classifyStatus: 'idle', // idle | loading | done | fail
    classifyHint: '',
    classifyConfidence: 0,
    classifyConfidencePercent: 0,
    showTypePicker: false,
    cloudTypeSource: '',
  },

  onLoad(options) {
    const nav = getNavLayout();
    this.setData({
      ...nav,
      noteFocus: options.focus === 'note',
    });
    this.initPage();
  },

  async onShow() {
    const { public_share_enabled: socialEnabled } = await loadFeatures();
    this.setData(socialEnabled ? { socialEnabled } : { socialEnabled, isPublic: false });
  },

  async initPage() {
    try {
      await ensureLogin();
      const res = await api.getTodayStatus();
      if (res.data?.uploaded) {
        showInfo(MSG.TODAY_UPLOADED);
        setTimeout(() => wx.navigateBack(), 1500);
        return;
      }
      this.fetchLocation();
      this.loadCloudTypes();
    } catch (err) {
      console.error('上传页初始化失败', err);
    }
  },

  async loadCloudTypes() {
    this.setData({ cloudTypesLoading: true });
    try {
      await ensureLogin();
      const res = await api.getCloudTypes();
      const items = res.data?.items || [];
      if (items.length > 0) {
        this.setData({ cloudTypes: items, cloudTypesLoading: false });
        return;
      }
    } catch (err) {
      console.error('加载云类型失败，使用本地兜底', err);
    }
    this.setData({
      cloudTypes: CLOUD_TYPES.map(({ name, code, description }) => ({
        name,
        code,
        description: description || '',
      })),
      cloudTypesLoading: false,
    });
  },

  chooseImage() {
    wx.chooseMedia({
      count: 1,
      mediaType: ['image'],
      sourceType: ['album', 'camera'],
      success: (res) => {
        const file = res.tempFiles[0];
        if (!file?.tempFilePath) {
          showInfo('未获取到图片');
          return;
        }
        if (file.size > 5 * 1024 * 1024) {
          showInfo('图片不能超过 5MB');
          return;
        }
        wx.compressImage({
          src: file.tempFilePath,
          quality: 50,
          success: ({ tempFilePath }) => {
            const applyImage = (path) => {
              this.setData({
                tempImagePath: path,
                canSubmit: true,
                submitError: '',
                'form.cloud_type': '',
                classifyStatus: 'loading',
                classifyHint: '',
                classifyConfidence: 0,
                classifyConfidencePercent: 0,
                showTypePicker: false,
                cloudTypeSource: '',
              });
              this.classifyImage(path);
            };
            wx.getFileInfo({
              filePath: tempFilePath,
              success: ({ size }) => {
                if (size > 1024 * 1024) {
                  this.setData({ tempImagePath: '', canSubmit: false, classifyStatus: 'fail' });
                  showInfo('图片压缩后仍超过 1 MB，请选择较小的图片');
                  return;
                }
                applyImage(tempFilePath);
              },
              fail: () => showInfo('图片处理失败，请重新选择'),
            });
          },
          fail: () => {
            this.setData({ tempImagePath: '', canSubmit: false, classifyStatus: 'fail' });
            showInfo('图片处理失败，请重新选择');
          },
        });
      },
      fail: () => {
        showInfo(MSG.NO_IMAGE);
      },
    });
  },

  async classifyImage(filePath) {
    this._classifyToken = (this._classifyToken || 0) + 1;
    const token = this._classifyToken;

    try {
      await ensureLogin();
      const res = await api.classifyCloudImage(filePath);
      if (token !== this._classifyToken || this.data.tempImagePath !== filePath) {
        return;
      }

      const data = res.data || {};
      const cloudType = data.cloud_type || '';
      const confidence = Number(data.confidence || 0);
      const threshold = Number(data.threshold != null ? data.threshold : 0.7);
      const source = data.source === 'fallback' ? 'fallback' : 'auto';
      const needPicker = source === 'fallback' || confidence < threshold || !cloudType;
      const confidencePercent = Math.round(confidence * 100);

      this.setData({
        'form.cloud_type': cloudType,
        classifyStatus: 'done',
        classifyHint: data.hint || '',
        classifyConfidence: confidence,
        classifyConfidencePercent: confidencePercent,
        showTypePicker: needPicker,
        cloudTypeSource: source,
      });
    } catch (err) {
      console.error('云型识别失败', err);
      if (token !== this._classifyToken || this.data.tempImagePath !== filePath) {
        return;
      }
      this.setData({
        classifyStatus: 'fail',
        classifyHint: '',
        showTypePicker: true,
      });
    }
  },

  retryClassify() {
    if (!this.data.tempImagePath || this.data.classifyStatus === 'loading') return;
    this.setData({
      classifyStatus: 'loading',
      classifyHint: '',
      showTypePicker: false,
    });
    this.classifyImage(this.data.tempImagePath);
  },

  toggleTypePicker() {
    this.setData({ showTypePicker: !this.data.showTypePicker });
  },

  removeImage() {
    this._classifyToken = (this._classifyToken || 0) + 1;
    this.setData({
      tempImagePath: '',
      canSubmit: false,
      'form.cloud_type': '',
      classifyStatus: 'idle',
      classifyHint: '',
      classifyConfidence: 0,
      classifyConfidencePercent: 0,
      showTypePicker: false,
      cloudTypeSource: '',
    });
  },

  onMoodSelect(e) {
    const { value, label } = e.currentTarget.dataset;
    this.setData({
      'form.mood': Number(value),
      'form.mood_label': label,
    });
  },

  onTypeSelect(e) {
    const name = e.currentTarget.dataset.name;
    const current = this.data.form.cloud_type;
    const next = current === name ? '' : name;
    const wasAuto = this.data.cloudTypeSource === 'auto';
    const wasLoading = this.data.classifyStatus === 'loading';
    if (wasLoading) this._classifyToken += 1;

    this.setData({
      classifyStatus: wasLoading ? 'done' : this.data.classifyStatus,
      'form.cloud_type': next,
      cloudTypeSource: next
        ? (wasAuto && next !== current ? 'auto_corrected' : 'manual')
        : '',
    });
  },

  onNoteInput(e) {
    const value = e.detail.value;
    this.setData({ 'form.note': value, noteLength: value.length });
  },

  onPublicToggle(e) {
    this.setData({ isPublic: isPublicShareEnabled() && e.detail.value });
  },

  onPublicChange(e) {
    this.setData({ publicDraft: { ...this.data.publicDraft, ...e.detail }, submitError: '' });
  },

  fetchLocation() {
    this.setData({
      locationLoading: true,
      locationFailed: false,
      locationDisplay: '正在获取位置...',
    });

    wx.getLocation({
      type: 'gcj02',
      success: async ({ latitude, longitude }) => {
        this.setData({
          'form.location_lat': latitude,
          'form.location_lng': longitude,
          locationLoading: false,
        });
        await this.resolveLocationDisplay(latitude, longitude);
      },
      fail: () => {
        this.setData({
          locationLoading: false,
          locationFailed: true,
          locationDisplay: '点击选择位置',
          'form.location_lat': '',
          'form.location_lng': '',
        });
        showInfo(MSG.LOCATION_AUTH);
      },
    });
  },

  async resolveLocationDisplay(lat, lng) {
    try {
      const res = await api.resolveLocation(lat, lng);
      const { display } = res.data || {};
      if (display) {
        this.setData({
          locationDisplay: `📍 ${display}`,
          locationFailed: false,
        });
        return;
      }
    } catch {
      // 静默失败
    }
    this.setData({
      locationDisplay: '📍 已获取当前位置',
      locationFailed: false,
    });
  },

  onLocationTap() {
    if (!this.data.locationFailed) return;
    this.chooseLocation();
  },

  chooseLocation() {
    wx.chooseLocation({
      success: async ({ latitude, longitude, name, address }) => {
        this.setData({
          'form.location_lat': latitude,
          'form.location_lng': longitude,
          'form.location_name': name || address,
          locationLoading: false,
          locationFailed: false,
        });
        if (name || address) {
          this.setData({
            locationDisplay: name ? `📍 ${name}` : `📍 ${address}`,
          });
          return;
        }
        await this.resolveLocationDisplay(latitude, longitude);
      },
      fail: () => {
        showInfo(MSG.LOCATION_FAIL);
      },
    });
  },

  async submitUpload() {
    if (this.data.submitting) return;

    if (!this.data.canSubmit || !this.data.tempImagePath) {
      showInfo(MSG.NO_IMAGE);
      return;
    }

    const { tempImagePath, form, cloudTypeSource, classifyConfidence, isPublic, publicDraft } = this.data;
    if (!form.mood) {
      showInfo(MSG.NO_MOOD);
      return;
    }

    this.setData({
      submitting: true,
      submitError: '',
      showUploadProgress: true,
      uploadProgress: 0,
      uploadPhase: 'prepare',
    });

    try {
      await ensureLogin();
      this.setData({ uploadPhase: 'uploading' });

      const formData = {
        mood: String(form.mood),
        mood_label: form.mood_label,
        collect_date: formatDate(),
        note: form.note || '',
        is_public: isPublic && isPublicShareEnabled() ? '1' : '0',
      };

      if (formData.is_public === '1') {
        if (publicDraft.caption.trim()) formData.public_caption = publicDraft.caption.trim();
        if (publicDraft.mood) formData.public_mood = String(publicDraft.mood);
      }
      if (form.cloud_type) {
        formData.cloud_type = form.cloud_type;
      }
      if (form.cloud_type && cloudTypeSource) {
        formData.cloud_type_source = cloudTypeSource;
      }
      if (form.cloud_type && classifyConfidence > 0 && cloudTypeSource === 'auto') {
        formData.cloud_type_confidence = String(classifyConfidence);
      }
      if (form.location_lat && form.location_lng) {
        formData.location_lat = String(form.location_lat);
        formData.location_lng = String(form.location_lng);
      }

      await api.uploadCloudImage(tempImagePath, formData, {
        loading: false,
        silent: true,
        onProgress: (progress) => this.setData({
          uploadProgress: progress,
          uploadPhase: progress === 100 ? 'saving' : 'uploading',
        }),
      });
      this.setData({ showUploadProgress: false });
      showSuccess(MSG.UPLOAD_SUCCESS);

      setTimeout(() => wx.navigateBack(), 1200);
    } catch (err) {
      console.error('上传失败', err);
      this.setData({
        submitting: false,
        submitError: err.message || MSG.UPLOAD_FAIL,
        showUploadProgress: false,
        uploadProgress: 0,
      });
    }
  },

  onClose() {
    wx.navigateBack();
  },
});
