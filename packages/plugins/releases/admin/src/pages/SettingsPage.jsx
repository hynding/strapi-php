import { useEffect, useMemo, useState } from 'react';
import { Box, Button, Field, Flex, SingleSelect, SingleSelectOption, Typography } from '@strapi/design-system';
import { Check } from '@strapi/icons';
import { Layouts, Page, useRBAC } from '@strapi/strapi/admin';
import { PERMISSIONS } from '../constants';
import { useReleasesApi, useRequest } from '../utils/api';
import { timezones } from '../utils/timezone';
import { useT } from '../utils/translate';

const NONE = '';

/** Settings › Releases: the time zone a new scheduled release starts in. */
export const SettingsPage = () => {
  const t = useT();
  const api = useReleasesApi();
  const request = useRequest();
  const zones = useMemo(timezones, []);
  const { allowedActions } = useRBAC({ update: PERMISSIONS.settingsUpdate });
  const [timezone, setTimezone] = useState(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    request(() => api.settings()).then((settings) => setTimezone(settings?.defaultTimezone ?? NONE));
  }, [api, request]);

  if (timezone === null) {
    return <Page.Loading />;
  }

  const save = async (event) => {
    event.preventDefault();
    setSaving(true);
    await request(
      () => api.saveSettings({ defaultTimezone: timezone === NONE ? null : timezone }),
      t('notification.settingsSaved', 'Settings saved')
    );
    setSaving(false);
  };

  return (
    <Page.Main>
      <Page.Title>{t('settings.title', 'Releases')}</Page.Title>
      <form onSubmit={save}>
        <Layouts.Header
          title={t('settings.title', 'Releases')}
          subtitle={t('settings.subtitle', 'Defaults for new releases')}
          primaryAction={
            allowedActions.canUpdate ? (
              <Button type="submit" startIcon={<Check />} loading={saving}>
                {t('form.save', 'Save')}
              </Button>
            ) : null
          }
        />
        <Layouts.Content>
          <Box background="neutral0" padding={6} shadow="filterShadow" hasRadius>
            <Flex direction="column" alignItems="stretch" gap={4}>
              <Typography variant="delta" tag="h2">
                {t('settings.scheduling', 'Scheduling')}
              </Typography>
              <Field.Root
                name="defaultTimezone"
                hint={t('settings.timezone.hint', "When unset, a new release starts in the browser's time zone.")}
                style={{ maxWidth: 400 }}
              >
                <Field.Label>{t('settings.timezone', 'Default time zone')}</Field.Label>
                <SingleSelect value={timezone} disabled={!allowedActions.canUpdate} onChange={(value) => setTimezone(String(value))}>
                  <SingleSelectOption value={NONE}>{t('settings.timezone.none', 'None')}</SingleSelectOption>
                  {zones.map((zone) => (
                    <SingleSelectOption key={zone} value={zone}>
                      {zone}
                    </SingleSelectOption>
                  ))}
                </SingleSelect>
                <Field.Hint />
              </Field.Root>
            </Flex>
          </Box>
        </Layouts.Content>
      </form>
    </Page.Main>
  );
};

export default SettingsPage;
