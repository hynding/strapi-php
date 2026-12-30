import { useIntl } from 'react-intl';
import { PLUGIN_ID } from '../constants';

export const translationId = (id) => `${PLUGIN_ID}.${id}`;

/** `t('list.title', 'Releases', values)`: the plugin's message, or its English default. */
export const useT = () => {
  const { formatMessage } = useIntl();

  return (id, defaultMessage, values) => formatMessage({ id: translationId(id), defaultMessage }, values);
};
