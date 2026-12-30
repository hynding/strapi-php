export const PLUGIN_ID = 'releases';

export const PERMISSIONS = {
  read: [{ action: 'plugin::releases.read', subject: null }],
  create: [{ action: 'plugin::releases.create', subject: null }],
  update: [{ action: 'plugin::releases.update', subject: null }],
  delete: [{ action: 'plugin::releases.delete', subject: null }],
  publish: [{ action: 'plugin::releases.publish', subject: null }],
  settingsRead: [{ action: 'plugin::releases.settings.read', subject: null }],
  settingsUpdate: [{ action: 'plugin::releases.settings.update', subject: null }],
};

export const PENDING_STATUSES = ['empty', 'ready', 'blocked'];

export const STATUS_VARIANT = {
  empty: 'neutral',
  ready: 'success',
  blocked: 'warning',
  done: 'success',
  partial: 'warning',
  failed: 'danger',
};
