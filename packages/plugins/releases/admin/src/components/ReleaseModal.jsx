import { useEffect, useMemo, useState } from 'react';
import { Button, Checkbox, Field, Flex, Modal, Radio, SingleSelect, SingleSelectOption, TextInput } from '@strapi/design-system';
import { browserTimezone, isoToZoned, timezones, zonedToIso } from '../utils/timezone';
import { useT } from '../utils/translate';

/**
 * Create or edit a release: its name, whether and when it is scheduled, and what happens when
 * one of its entries cannot be published.
 */
export const ReleaseModal = ({ open, release, defaultTimezone, onClose, onSubmit }) => {
  const t = useT();
  const zones = useMemo(timezones, []);
  const [values, setValues] = useState(() => initialValues(release, defaultTimezone));
  const [errors, setErrors] = useState({});
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    if (open) {
      setValues(initialValues(release, defaultTimezone));
      setErrors({});
    }
  }, [open, release, defaultTimezone]);

  const set = (key) => (value) => setValues((current) => ({ ...current, [key]: value }));

  const submit = async (event) => {
    event.preventDefault();
    const found = {};
    if (values.name.trim() === '') {
      found.name = t('form.error.name', 'A release needs a name');
    }
    const scheduledAt = values.scheduled ? zonedToIso(values.when, values.timezone) : null;
    if (values.scheduled && scheduledAt === null) {
      found.when = t('form.error.when', 'Pick a date and a time');
    } else if (scheduledAt !== null && Date.parse(scheduledAt) <= Date.now()) {
      found.when = t('form.error.past', 'Pick a time in the future');
    }
    setErrors(found);
    if (Object.keys(found).length > 0) {
      return;
    }
    setSubmitting(true);
    const body = {
      name: values.name.trim(),
      mode: values.mode,
      scheduledAt,
      timezone: values.scheduled ? values.timezone : null,
    };
    const saved = await onSubmit(body);
    setSubmitting(false);
    if (saved !== undefined) {
      onClose();
    }
  };

  return (
    <Modal.Root open={open} onOpenChange={(next) => !next && onClose()}>
      <Modal.Content>
        <form onSubmit={submit}>
          <Modal.Header>
            <Modal.Title>
              {release ? t('form.title.edit', 'Edit release') : t('form.title.create', 'New release')}
            </Modal.Title>
          </Modal.Header>
          <Modal.Body>
            <Flex direction="column" alignItems="stretch" gap={5}>
              <Field.Root name="name" error={errors.name} required>
                <Field.Label>{t('form.name', 'Name')}</Field.Label>
                <TextInput value={values.name} onChange={(event) => set('name')(event.target.value)} />
                <Field.Error />
              </Field.Root>

              <Checkbox checked={values.scheduled} onCheckedChange={(checked) => set('scheduled')(checked === true)}>
                {t('form.schedule', 'Schedule this release')}
              </Checkbox>

              {values.scheduled && (
                <Flex gap={4} alignItems="flex-start">
                  <Field.Root name="when" error={errors.when} required style={{ flex: 1 }}>
                    <Field.Label>{t('form.when', 'Date and time')}</Field.Label>
                    <TextInput type="datetime-local" value={values.when} onChange={(event) => set('when')(event.target.value)} />
                    <Field.Error />
                  </Field.Root>
                  <Field.Root name="timezone" required style={{ flex: 1 }}>
                    <Field.Label>{t('form.timezone', 'Time zone')}</Field.Label>
                    <SingleSelect value={values.timezone} onChange={(value) => set('timezone')(String(value))}>
                      {zones.map((zone) => (
                        <SingleSelectOption key={zone} value={zone}>
                          {zone}
                        </SingleSelectOption>
                      ))}
                    </SingleSelect>
                  </Field.Root>
                </Flex>
              )}

              <Field.Root name="mode">
                <Field.Label>{t('form.mode', 'If an entry cannot be published')}</Field.Label>
                <Radio.Group value={values.mode} onValueChange={set('mode')}>
                  <Radio.Item value="all-required">
                    {t('form.mode.all-required', 'Publish nothing: every entry must succeed')}
                  </Radio.Item>
                  <Radio.Item value="allow-partial">
                    {t('form.mode.allow-partial', 'Skip that entry and publish the others')}
                  </Radio.Item>
                </Radio.Group>
              </Field.Root>
            </Flex>
          </Modal.Body>
          <Modal.Footer>
            <Modal.Close>
              <Button variant="tertiary">{t('form.cancel', 'Cancel')}</Button>
            </Modal.Close>
            <Button type="submit" loading={submitting}>
              {release ? t('form.save', 'Save') : t('form.create', 'Create')}
            </Button>
          </Modal.Footer>
        </form>
      </Modal.Content>
    </Modal.Root>
  );
};

const initialValues = (release, defaultTimezone) => {
  const timezone = release?.timezone ?? defaultTimezone ?? browserTimezone();

  return {
    name: release?.name ?? '',
    scheduled: Boolean(release?.scheduledAt),
    when: isoToZoned(release?.scheduledAt, timezone),
    timezone,
    mode: release?.mode ?? 'all-required',
  };
};
