import type { Metadata } from 'next';
import { AgentApprovalQueuePage } from '@/src/modules/agents/pages/agent-approval-queue';

export const metadata: Metadata = { title: 'Agent Approval Queue — OleKard Admin' };

export default function AgentApprovalsRoute() {
  return <AgentApprovalQueuePage />;
}
