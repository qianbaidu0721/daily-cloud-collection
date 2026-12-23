const { MOODS } = require('../../utils/constants');

Component({
  properties: { caption: String, mood: Number, disabled: Boolean },
  data: { moods: MOODS },
  methods: {
    changeCaption(e) {
      if (!this.properties.disabled) this.triggerEvent('change', { caption: e.detail.value });
    },
    changeMood(e) {
      if (!this.properties.disabled) this.triggerEvent('change', { mood: Number(e.currentTarget.dataset.mood) });
    },
  },
});
