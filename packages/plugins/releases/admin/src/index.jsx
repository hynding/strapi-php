import { PaperPlane } from '@strapi/icons';
import { PERMISSIONS, PLUGIN_ID } from './constants';
import { extendContentManager } from './content-manager';
import { translationId } from './utils/translate';

/**
 * strapi-php's Releases plugin: the Releases page, Settings › Releases, and "Add to release" in
 * the Content Manager. Written against Strapi's public admin plugin API.
 */
export default {
  register(app) {
    app.addMenuLink({
      to: `plugins/${PLUGIN_ID}`,
      icon: PaperPlane,
      intlLabel: { id: translationId('plugin.name'), defaultMessage: 'Releases' },
      permissions: PERMISSIONS.read,
      position: 2,
      Component: () => import('./pages/App'),
    });

    app.addSettingsLink('global', {
      id: PLUGIN_ID,
      to: PLUGIN_ID,
      intlLabel: { id: translationId('settings.title'), defaultMessage: 'Releases' },
      permissions: PERMISSIONS.settingsRead,
      Component: () => import('./pages/SettingsPage'),
    });

    app.registerPlugin({ id: PLUGIN_ID, name: PLUGIN_ID });
  },

  bootstrap(app) {
    extendContentManager(app);
  },
};
