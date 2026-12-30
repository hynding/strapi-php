import { useEffect, useState } from 'react';
import { useIntl } from 'react-intl';
import { Button, EmptyStateLayout, Field, Flex, Loader, Modal, Radio, SingleSelect, SingleSelectOption } from '@strapi/design-system';
import { useReleasesApi, useRequest } from '../utils/api';
import { formatInZone } from '../utils/timezone';
import { useT } from '../utils/translate';

/**
 * The body and footer of the "Add to release" dialog: pick a pending release and whether the
 * documents are published or unpublished by it.
 */
export const AddToRelease = ({ documents, contentType, onClose, onAdded }) => {
  const t = useT();
  const { locale } = useIntl();
  const api = useReleasesApi();
  const request = useRequest();
  const [releases, setReleases] = useState(null);
  const [releaseId, setReleaseId] = useState(null);
  const [action, setAction] = useState('publish');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    request(() => api.list({ status: 'pending', sort: 'scheduledAt:asc', pageSize: 100 })).then((result) => {
      const pending = result?.data ?? [];
      setReleases(pending);
      setReleaseId(pending[0] ? String(pending[0].id) : null);
    });
  }, [api, request]);

  const add = async () => {
    setSaving(true);
    const entries = documents.map((document) => ({
      contentType,
      entryDocumentId: document.documentId,
      locale: document.locale ?? null,
      action,
    }));
    const added = await request(
      () => api.addEntries(releaseId, entries),
      t('notification.added', '{count, plural, one {Entry added} other {# entries added}} to the release', { count: entries.length })
    );
    setSaving(false);
    if (added !== undefined) {
      onAdded?.();
      onClose();
    }
  };

  return (
    <>
      <Modal.Body>
        {releases === null ? (
          <Flex justifyContent="center">
            <Loader small />
          </Flex>
        ) : releases.length === 0 ? (
          <EmptyStateLayout content={t('add.none', 'There is no pending release. Create one on the Releases page first.')} />
        ) : (
          <Flex direction="column" alignItems="stretch" gap={5}>
            <Field.Root name="release" required>
              <Field.Label>{t('add.release', 'Release')}</Field.Label>
              <SingleSelect value={releaseId} onChange={(value) => setReleaseId(String(value))}>
                {releases.map((release) => (
                  <SingleSelectOption key={release.id} value={String(release.id)}>
                    {release.scheduledAt
                      ? `${release.name} (${formatInZone(release.scheduledAt, release.timezone, locale)})`
                      : release.name}
                  </SingleSelectOption>
                ))}
              </SingleSelect>
            </Field.Root>
            <Field.Root name="action">
              <Field.Label>{t('add.action', 'When the release goes out')}</Field.Label>
              <Radio.Group value={action} onValueChange={setAction}>
                <Radio.Item value="publish">{t('add.publish', 'Publish')}</Radio.Item>
                <Radio.Item value="unpublish">{t('add.unpublish', 'Unpublish')}</Radio.Item>
              </Radio.Group>
            </Field.Root>
          </Flex>
        )}
      </Modal.Body>
      <Modal.Footer>
        <Button variant="tertiary" onClick={onClose}>
          {t('form.cancel', 'Cancel')}
        </Button>
        <Button onClick={add} loading={saving} disabled={!releaseId}>
          {t('add.submit', 'Add')}
        </Button>
      </Modal.Footer>
    </>
  );
};
