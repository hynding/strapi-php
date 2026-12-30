import { useCallback, useEffect, useState } from 'react';
import { useIntl } from 'react-intl';
import { useNavigate } from 'react-router-dom';
import {
  Box,
  Button,
  EmptyStateLayout,
  Flex,
  Tabs,
  Table,
  Tbody,
  Td,
  Th,
  Thead,
  Tr,
  Typography,
} from '@strapi/design-system';
import { Plus } from '@strapi/icons';
import { Layouts, Page, useRBAC } from '@strapi/strapi/admin';
import { PERMISSIONS } from '../constants';
import { ReleaseModal } from '../components/ReleaseModal';
import { StatusBadge } from '../components/StatusBadge';
import { useReleasesApi, useRequest } from '../utils/api';
import { formatInZone } from '../utils/timezone';
import { useT } from '../utils/translate';

const PAGE_SIZE = 20;

/** The releases: pending ones by scheduled date, released ones by release date, in two tabs. */
export const ReleasesPage = () => {
  const t = useT();
  const { locale } = useIntl();
  const navigate = useNavigate();
  const api = useReleasesApi();
  const request = useRequest();
  const { allowedActions } = useRBAC({ create: PERMISSIONS.create });
  const [tab, setTab] = useState('pending');
  const [page, setPage] = useState(1);
  const [result, setResult] = useState(null);
  const [settings, setSettings] = useState(null);
  const [creating, setCreating] = useState(false);

  const load = useCallback(async () => {
    const sort = tab === 'pending' ? 'scheduledAt:asc' : 'releasedAt:desc';
    const loaded = await request(() => api.list({ status: tab, sort, page, pageSize: PAGE_SIZE }));
    setResult(loaded ?? { data: [], meta: { pagination: { page: 1, pageCount: 1, total: 0 } } });
  }, [api, request, tab, page]);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    api.settings().then(setSettings, () => setSettings({ defaultTimezone: null }));
  }, [api]);

  const create = async (body) => {
    const created = await request(() => api.create(body), t('notification.created', 'Release created'));
    if (created) {
      navigate(String(created.id));
    }
    return created;
  };

  const pagination = result?.meta?.pagination;

  return (
    <Page.Main>
      <Page.Title>{t('plugin.name', 'Releases')}</Page.Title>
      <Layouts.Header
        title={t('plugin.name', 'Releases')}
        subtitle={t('list.subtitle', 'Publish and unpublish entries together, now or on a schedule')}
        primaryAction={
          allowedActions.canCreate ? (
            <Button startIcon={<Plus />} onClick={() => setCreating(true)}>
              {t('list.new', 'New release')}
            </Button>
          ) : null
        }
      />
      <Layouts.Content>
        <Tabs.Root
          value={tab}
          onValueChange={(next) => {
            setTab(next);
            setPage(1);
          }}
        >
          <Tabs.List aria-label={t('plugin.name', 'Releases')}>
            <Tabs.Trigger value="pending">{t('list.tab.pending', 'Pending')}</Tabs.Trigger>
            <Tabs.Trigger value="released">{t('list.tab.released', 'Released')}</Tabs.Trigger>
          </Tabs.List>
        </Tabs.Root>
        <Box paddingTop={4}>
          {result === null ? (
            <Page.Loading />
          ) : result.data.length === 0 ? (
            <EmptyStateLayout
              content={
                tab === 'pending'
                  ? t('list.empty.pending', 'No pending release')
                  : t('list.empty.released', 'Nothing has been released yet')
              }
            />
          ) : (
            <Table colCount={5} rowCount={result.data.length + 1}>
              <Thead>
                <Tr>
                  <Th>
                    <Typography variant="sigma">{t('list.column.name', 'Name')}</Typography>
                  </Th>
                  <Th>
                    <Typography variant="sigma">
                      {tab === 'pending' ? t('list.column.scheduled', 'Scheduled') : t('list.column.released', 'Released')}
                    </Typography>
                  </Th>
                  <Th>
                    <Typography variant="sigma">{t('list.column.entries', 'Entries')}</Typography>
                  </Th>
                  <Th>
                    <Typography variant="sigma">{t('list.column.mode', 'Mode')}</Typography>
                  </Th>
                  <Th>
                    <Typography variant="sigma">{t('list.column.status', 'Status')}</Typography>
                  </Th>
                </Tr>
              </Thead>
              <Tbody>
                {result.data.map((release) => (
                  <Tr key={release.id} onClick={() => navigate(String(release.id))} style={{ cursor: 'pointer' }}>
                    <Td>
                      <Typography fontWeight="bold">{release.name}</Typography>
                    </Td>
                    <Td>
                      <Typography>
                        {tab === 'pending'
                          ? formatInZone(release.scheduledAt, release.timezone, locale) ?? t('list.notScheduled', 'Not scheduled')
                          : formatInZone(release.releasedAt, release.timezone, locale)}
                      </Typography>
                    </Td>
                    <Td>
                      <Typography>{release.entries.total}</Typography>
                    </Td>
                    <Td>
                      <Typography>
                        {release.mode === 'allow-partial'
                          ? t('mode.allow-partial', 'Partial allowed')
                          : t('mode.all-required', 'All or nothing')}
                      </Typography>
                    </Td>
                    <Td>
                      <StatusBadge status={release.status} />
                    </Td>
                  </Tr>
                ))}
              </Tbody>
            </Table>
          )}
          {pagination && pagination.pageCount > 1 && (
            <Flex justifyContent="flex-end" gap={2} paddingTop={4}>
              <Button variant="tertiary" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                {t('list.previous', 'Previous')}
              </Button>
              <Typography>
                {t('list.page', 'Page {page} of {pageCount}', { page, pageCount: pagination.pageCount })}
              </Typography>
              <Button variant="tertiary" disabled={page >= pagination.pageCount} onClick={() => setPage(page + 1)}>
                {t('list.next', 'Next')}
              </Button>
            </Flex>
          )}
        </Box>
      </Layouts.Content>
      <ReleaseModal
        open={creating}
        release={null}
        defaultTimezone={settings?.defaultTimezone}
        onClose={() => setCreating(false)}
        onSubmit={create}
      />
    </Page.Main>
  );
};
