import { useCallback, useEffect, useState } from 'react';
import { useIntl } from 'react-intl';
import { useNavigate, useParams } from 'react-router-dom';
import {
  Box,
  Button,
  EmptyStateLayout,
  Flex,
  IconButton,
  SingleSelect,
  SingleSelectOption,
  Table,
  Tbody,
  Td,
  TextButton,
  Th,
  Thead,
  Tr,
  Typography,
} from '@strapi/design-system';
import { ArrowClockwise, ArrowLeft, PaperPlane, Pencil, Plus, Trash } from '@strapi/icons';
import { Layouts, Page, useRBAC } from '@strapi/strapi/admin';
import { PENDING_STATUSES, PERMISSIONS } from '../constants';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { ReleaseModal } from '../components/ReleaseModal';
import { StatusBadge } from '../components/StatusBadge';
import { useReleasesApi, useRequest } from '../utils/api';
import { editViewPath, useContentTypes } from '../utils/content-types';
import { formatInZone } from '../utils/timezone';
import { useT } from '../utils/translate';

const REASON_LABELS = {
  'validation-error': 'Does not pass validation',
  error: 'Cannot be published',
  waiting: 'Not attempted: another entry failed',
  'server-unavailable': 'The server was not available at the scheduled time',
};

/** One release: its schedule and status, its entries, and what can be done with it. */
export const ReleaseDetailsPage = () => {
  const t = useT();
  const { locale } = useIntl();
  const { id } = useParams();
  const navigate = useNavigate();
  const api = useReleasesApi();
  const request = useRequest();
  const contentTypes = useContentTypes();
  const { allowedActions } = useRBAC({
    create: PERMISSIONS.create,
    update: PERMISSIONS.update,
    delete: PERMISSIONS.delete,
    publish: PERMISSIONS.publish,
  });
  const [release, setRelease] = useState(null);
  const [entries, setEntries] = useState([]);
  const [missing, setMissing] = useState(false);
  const [dialog, setDialog] = useState(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    try {
      const [loaded, loadedEntries] = await Promise.all([api.findOne(id), api.entries(id)]);
      setRelease(loaded);
      setEntries(loadedEntries);
    } catch {
      setMissing(true);
    }
  }, [api, id]);

  useEffect(() => {
    load();
  }, [load]);

  if (missing) {
    return <Page.Error />;
  }
  if (release === null) {
    return <Page.Loading />;
  }

  const pending = PENDING_STATUSES.includes(release.status);
  const canEditEntries = pending && allowedActions.canUpdate;

  const run = async (call, success) => {
    setBusy(true);
    const result = await request(call, success);
    setBusy(false);
    if (result !== undefined) {
      await load();
    }
    return result;
  };

  const publish = () =>
    run(() => api.publish(id), t('notification.published', 'Release published')).then(() => setDialog(null));

  const remove = async () => {
    const removed = await request(() => api.remove(id), t('notification.deleted', 'Release deleted'));
    if (removed !== undefined) {
      navigate('..', { relative: 'path' });
    }
  };

  const fromSkipped = async () => {
    const created = await request(() => api.fromSkipped(id), t('notification.created', 'Release created'));
    if (created) {
      navigate(`../${created.id}`, { relative: 'path' });
    }
  };

  const summary = release.scheduledAt
    ? t('details.scheduled', 'Scheduled for {date}', { date: formatInZone(release.scheduledAt, release.timezone, locale) })
    : t('details.notScheduled', 'Not scheduled');

  return (
    <Page.Main>
      <Page.Title>{release.name}</Page.Title>
      <Layouts.Header
        navigationAction={
          <TextButton startIcon={<ArrowLeft />} onClick={() => navigate('..', { relative: 'path' })}>
            {t('details.back', 'Back')}
          </TextButton>
        }
        title={release.name}
        subtitle={
          release.releasedAt
            ? t('details.released', 'Released {date}', { date: formatInZone(release.releasedAt, release.timezone, locale) })
            : summary
        }
        secondaryAction={<StatusBadge status={release.status} />}
        primaryAction={
          <Flex gap={2}>
            {pending && (
              <IconButton label={t('details.refresh', 'Check entries again')} onClick={() => run(() => api.refresh(id))} disabled={busy}>
                <ArrowClockwise />
              </IconButton>
            )}
            {pending && allowedActions.canUpdate && (
              <IconButton label={t('details.edit', 'Edit')} onClick={() => setDialog('edit')}>
                <Pencil />
              </IconButton>
            )}
            {allowedActions.canDelete && (
              <IconButton label={t('details.delete', 'Delete')} onClick={() => setDialog('delete')}>
                <Trash />
              </IconButton>
            )}
            {!pending && release.status !== 'done' && allowedActions.canCreate && (
              <Button variant="secondary" startIcon={<Plus />} onClick={fromSkipped}>
                {t('details.fromSkipped', 'New release with the skipped entries')}
              </Button>
            )}
            {pending && allowedActions.canPublish && (
              <Button startIcon={<PaperPlane />} disabled={release.status !== 'ready' || busy} onClick={() => setDialog('publish')}>
                {t('details.publish', 'Publish now')}
              </Button>
            )}
          </Flex>
        }
      />
      <Layouts.Content>
        <Flex gap={6} paddingBottom={4}>
          <Typography textColor="neutral600">
            {release.mode === 'allow-partial'
              ? t('details.mode.allow-partial', 'An entry that cannot be published is skipped; the others are published.')
              : t('details.mode.all-required', 'Every entry must succeed, or nothing is published.')}
          </Typography>
          <Typography textColor="neutral600">
            {pending
              ? t('details.counts', '{ready} of {total} entries ready', { ready: release.entries.ready, total: release.entries.total })
              : t('details.outcomes', '{published} published, {unpublished} unpublished, {skipped} skipped', {
                  published: release.entries.published ?? 0,
                  unpublished: release.entries.unpublished ?? 0,
                  skipped: release.entries.skipped ?? 0,
                })}
          </Typography>
        </Flex>
        {entries.length === 0 ? (
          <EmptyStateLayout
            content={t(
              'details.empty',
              'No entries yet. Add entries from the Content Manager, with "Add to release" on an entry or on a selection of entries.'
            )}
          />
        ) : (
          <Table colCount={6} rowCount={entries.length + 1}>
            <Thead>
              <Tr>
                <Th>
                  <Typography variant="sigma">{t('details.column.entry', 'Entry')}</Typography>
                </Th>
                <Th>
                  <Typography variant="sigma">{t('details.column.contentType', 'Content type')}</Typography>
                </Th>
                <Th>
                  <Typography variant="sigma">{t('details.column.locale', 'Locale')}</Typography>
                </Th>
                <Th>
                  <Typography variant="sigma">{t('details.column.action', 'Action')}</Typography>
                </Th>
                <Th>
                  <Typography variant="sigma">
                    {pending ? t('details.column.readiness', 'Readiness') : t('details.column.outcome', 'Outcome')}
                  </Typography>
                </Th>
                <Th>
                  <Typography variant="sigma">{''}</Typography>
                </Th>
              </Tr>
            </Thead>
            <Tbody>
              {entries.map((entry) => {
                const type = contentTypes[entry.contentType];
                return (
                  <Tr key={entry.id}>
                    <Td>
                      {entry.document.deleted ? (
                        <Typography textColor="neutral500">{t('details.deleted', 'Deleted entry')}</Typography>
                      ) : (
                        <TextButton
                          onClick={() => navigate(editViewPath(entry.contentType, type?.kind, entry.entryDocumentId, entry.locale))}
                        >
                          {entry.document.title || entry.entryDocumentId}
                        </TextButton>
                      )}
                    </Td>
                    <Td>
                      <Typography>{type?.displayName ?? entry.contentType}</Typography>
                    </Td>
                    <Td>
                      <Typography>{entry.locale ?? '-'}</Typography>
                    </Td>
                    <Td>
                      {canEditEntries ? (
                        <SingleSelect
                          size="S"
                          aria-label={t('details.column.action', 'Action')}
                          value={entry.action}
                          onChange={(action) => run(() => api.setEntryAction(id, entry.id, String(action)))}
                        >
                          <SingleSelectOption value="publish">{t('action.publish', 'Publish')}</SingleSelectOption>
                          <SingleSelectOption value="unpublish">{t('action.unpublish', 'Unpublish')}</SingleSelectOption>
                        </SingleSelect>
                      ) : (
                        <Typography>
                          {entry.action === 'unpublish' ? t('action.unpublish', 'Unpublish') : t('action.publish', 'Publish')}
                        </Typography>
                      )}
                    </Td>
                    <Td>
                      <EntryState entry={entry} pending={pending} />
                    </Td>
                    <Td>
                      {canEditEntries && (
                        <IconButton
                          label={t('details.removeEntry', 'Remove from release')}
                          variant="ghost"
                          onClick={() => run(() => api.removeEntry(id, entry.id))}
                        >
                          <Trash />
                        </IconButton>
                      )}
                    </Td>
                  </Tr>
                );
              })}
            </Tbody>
          </Table>
        )}
      </Layouts.Content>

      <ReleaseModal
        open={dialog === 'edit'}
        release={release}
        defaultTimezone={release.timezone}
        onClose={() => setDialog(null)}
        onSubmit={(body) => run(() => api.update(id, body), t('notification.saved', 'Release saved'))}
      />
      <ConfirmDialog
        open={dialog === 'delete'}
        title={t('details.delete.title', 'Delete this release?')}
        confirmLabel={t('details.delete', 'Delete')}
        onConfirm={remove}
        onClose={() => setDialog(null)}
      >
        {t('details.delete.body', 'Its entries stay as they are: deleting a release publishes or unpublishes nothing.')}
      </ConfirmDialog>
      <ConfirmDialog
        open={dialog === 'publish'}
        title={t('details.publish.title', 'Publish this release now?')}
        confirmLabel={t('details.publish', 'Publish now')}
        variant="default"
        onConfirm={publish}
        onClose={() => setDialog(null)}
      >
        {t('details.publish.body', '{count} entries will be published or unpublished.', { count: release.entries.total })}
      </ConfirmDialog>
    </Page.Main>
  );
};

const EntryState = ({ entry, pending }) => {
  const t = useT();
  if (pending) {
    if (entry.isReady) {
      return <Typography textColor="success600">{t('entry.ready', 'Ready')}</Typography>;
    }
    return <Reason entry={entry} />;
  }
  if (entry.outcome === 'skipped') {
    return <Reason entry={entry} prefix={t('entry.skipped', 'Skipped')} />;
  }
  return (
    <Typography textColor="success600">
      {entry.outcome === 'unpublished' ? t('entry.unpublished', 'Unpublished') : t('entry.published', 'Published')}
    </Typography>
  );
};

const Reason = ({ entry, prefix }) => {
  const t = useT();
  const reason = entry.reason ? t(`reason.${entry.reason}`, REASON_LABELS[entry.reason] ?? entry.reason) : t('entry.notReady', 'Not ready');

  return (
    <Box>
      <Typography textColor="danger600">{prefix ? `${prefix}: ${reason}` : reason}</Typography>
      {entry.detail && (
        <Typography tag="p" variant="pi" textColor="neutral600">
          {entry.detail}
        </Typography>
      )}
    </Box>
  );
};
