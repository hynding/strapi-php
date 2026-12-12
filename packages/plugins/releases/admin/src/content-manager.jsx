import { useCallback, useEffect, useState } from 'react';
import { useIntl } from 'react-intl';
import { useNavigate } from 'react-router-dom';
import { Box, Flex, TextButton, Typography } from '@strapi/design-system';
import { PaperPlane } from '@strapi/icons';
import { useRBAC } from '@strapi/strapi/admin';
import { PERMISSIONS, PLUGIN_ID } from './constants';
import { AddToRelease } from './components/AddToRelease';
import { useReleasesApi } from './utils/api';
import { useContentTypes } from './utils/content-types';
import { formatInZone } from './utils/timezone';
import { translationId } from './utils/translate';

const useCanAddEntries = (model) => {
  const { allowedActions } = useRBAC({ update: PERMISSIONS.update });
  const types = useContentTypes();

  return allowedActions.canUpdate && types[model]?.draftAndPublish === true;
};

/** Edit view: "Add to release" in the actions menu of a saved document. */
const AddToReleaseAction = ({ model, documentId, document }) => {
  const { formatMessage } = useIntl();
  const allowed = useCanAddEntries(model);

  if (!allowed || !documentId) {
    return null;
  }

  return {
    label: formatMessage({ id: translationId('add.label'), defaultMessage: 'Add to release' }),
    icon: <PaperPlane />,
    position: ['panel', 'table-row'],
    dialog: {
      type: 'modal',
      title: formatMessage({ id: translationId('add.title'), defaultMessage: 'Add to release' }),
      content: ({ onClose }) => (
        <AddToRelease
          contentType={model}
          documents={[{ documentId, locale: document?.locale ?? null }]}
          onClose={onClose}
          onAdded={() => window.dispatchEvent(new Event(RELEASES_CHANGED))}
        />
      ),
    },
  };
};

/** List view: "Add to release" for the selected documents. */
const AddToReleaseBulkAction = ({ model, documents }) => {
  const { formatMessage } = useIntl();
  const allowed = useCanAddEntries(model);

  if (!allowed || documents.length === 0) {
    return null;
  }

  return {
    label: formatMessage({ id: translationId('add.label'), defaultMessage: 'Add to release' }),
    variant: 'tertiary',
    dialog: {
      type: 'modal',
      title: formatMessage({ id: translationId('add.title'), defaultMessage: 'Add to release' }),
      content: ({ onClose }) => (
        <AddToRelease
          contentType={model}
          documents={documents.map((document) => ({ documentId: document.documentId, locale: document.locale ?? null }))}
          onClose={onClose}
        />
      ),
    },
  };
};

const RELEASES_CHANGED = `${PLUGIN_ID}:changed`;

/** Edit view side panel: the pending releases this document is in. */
const ReleasesPanel = ({ model, documentId, document }) => {
  const { formatMessage, locale } = useIntl();
  const navigate = useNavigate();
  const api = useReleasesApi();
  const { allowedActions } = useRBAC({ read: PERMISSIONS.read });
  const types = useContentTypes();
  const [rows, setRows] = useState([]);
  const documentLocale = document?.locale ?? null;
  const visible = allowedActions.canRead && Boolean(documentId) && types[model]?.draftAndPublish === true;

  const load = useCallback(() => {
    if (!visible) {
      return;
    }
    const params = { contentType: model, entryDocumentId: documentId };
    if (documentLocale) {
      params.locale = documentLocale;
    }
    api.ofDocument(params).then(setRows, () => setRows([]));
  }, [api, model, documentId, documentLocale, visible]);

  useEffect(() => {
    load();
    window.addEventListener(RELEASES_CHANGED, load);
    return () => window.removeEventListener(RELEASES_CHANGED, load);
  }, [load]);

  if (!visible || rows.length === 0) {
    return null;
  }

  return {
    title: formatMessage({ id: translationId('panel.title'), defaultMessage: 'Releases' }),
    content: (
      <Flex direction="column" alignItems="stretch" gap={3} width="100%">
        {rows.map(({ release, entry }) => (
          <Box key={entry.id}>
            <TextButton onClick={() => navigate(`/plugins/${PLUGIN_ID}/${release.id}`)}>{release.name}</TextButton>
            <Typography tag="p" variant="pi" textColor="neutral600">
              {entry.action === 'unpublish'
                ? formatMessage({ id: translationId('panel.unpublish'), defaultMessage: 'Unpublishes this entry' })
                : formatMessage({ id: translationId('panel.publish'), defaultMessage: 'Publishes this entry' })}
              {release.scheduledAt ? `, ${formatInZone(release.scheduledAt, release.timezone, locale)}` : ''}
            </Typography>
          </Box>
        ))}
      </Flex>
    ),
  };
};

export const extendContentManager = (app) => {
  const contentManager = app.getPlugin('content-manager');
  if (!contentManager?.apis) {
    return;
  }
  contentManager.apis.addDocumentAction((actions) => {
    const index = actions.findIndex((action) => action.type === 'unpublish');
    const next = [...actions];
    next.splice(index === -1 ? next.length : index + 1, 0, AddToReleaseAction);
    return next;
  });
  contentManager.apis.addBulkAction((actions) => [...actions, AddToReleaseBulkAction]);
  contentManager.apis.addEditViewSidePanel((panels) => [...panels, ReleasesPanel]);
};
