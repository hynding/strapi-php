import { Status, Typography } from '@strapi/design-system';
import { STATUS_VARIANT } from '../constants';
import { useT } from '../utils/translate';

export const STATUS_LABELS = {
  empty: 'No entries',
  ready: 'Ready',
  blocked: 'Blocked',
  done: 'Done',
  partial: 'Partly done',
  failed: 'Failed',
};

export const StatusBadge = ({ status }) => {
  const t = useT();

  return (
    <Status variant={STATUS_VARIANT[status] ?? 'neutral'} size="S">
      <Typography tag="span" variant="omega" fontWeight="bold">
        {t(`status.${status}`, STATUS_LABELS[status] ?? status)}
      </Typography>
    </Status>
  );
};
