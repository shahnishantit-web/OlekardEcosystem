import { Badge } from '@/components/ui/Badge';
import type { BadgeVariant } from '@/components/ui/Badge';
import type { PayoutRequestStatus } from '@/lib/api/payment';

const variantMap: Record<PayoutRequestStatus, BadgeVariant> = {
  pending_verification: 'warning',
  awaiting_approval:    'warning',
  reserved:             'warning',
  reservation_pending:  'warning',
  approved:             'info',
  executing:            'info',
  pending_settlement:   'warning',
  settled:              'success',
  failed:               'error',
  manual_review:        'warning',
  cancelled:            'neutral',
};

const labelMap: Record<PayoutRequestStatus, string> = {
  pending_verification: 'Pending Verification',
  awaiting_approval:    'Awaiting Approval',
  reserved:             'Reserved',
  reservation_pending:  'Reservation Pending',
  approved:             'Approved',
  executing:            'Executing',
  pending_settlement:   'Pending Settlement',
  settled:              'Settled',
  failed:               'Failed',
  manual_review:        'Manual Review',
  cancelled:            'Cancelled',
};

interface Props {
  status: PayoutRequestStatus;
}

export function PayoutStatusBadge({ status }: Props) {
  return <Badge label={labelMap[status]} variant={variantMap[status]} />;
}
