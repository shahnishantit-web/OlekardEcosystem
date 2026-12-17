import React from 'react';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { EventOrganisationsPage } from '@/src/modules/community/pages/event-organisations';
import { useAuth } from '@/lib/auth/context';

jest.mock('@/lib/auth/context', () => ({ useAuth: jest.fn() }));
jest.mock('next/navigation', () => ({ useRouter: () => ({ push: jest.fn() }) }));

const mockUseAuth = useAuth as jest.MockedFunction<typeof useAuth>;

describe('P26 independent Events organisation onboarding', () => {
  beforeEach(() => {
    Object.defineProperty(globalThis, 'crypto', {
      configurable: true,
      value: { randomUUID: jest.fn(() => 'event-org-idempotency-key') },
    });
  });

  it('submits an Events-only organisation request and explains the separate approval path', async () => {
    const user = userEvent.setup();
    const client = {
      get: jest.fn().mockResolvedValue({ data: [] }),
      post: jest.fn().mockResolvedValue({ data: { id: 'event-org-1', status: 'pending_review' } }),
      delete: jest.fn(),
    };
    mockUseAuth.mockReturnValue({
      authenticatedClient: client as never,
      hasPermission: () => true,
    } as never);

    render(<EventOrganisationsPage />);
    expect(await screen.findByText(/Events-only organisation lifecycle/)).toBeInTheDocument();
    expect(screen.getByText(/independent reviewer/)).toBeInTheDocument();
    expect(screen.getByText(/does not create shared Identity organisation memberships/)).toBeInTheDocument();

    await user.type(screen.getByLabelText('Organisation name'), 'Gaborone Arts Collective');
    await user.type(screen.getByLabelText('Registry reference'), 'GAC-2026');
    await user.type(screen.getByRole('textbox', { name: /Evidence reference/ }), 'registry-file-2026-12');
    await user.click(screen.getByRole('button', { name: 'Submit organisation' }));

    await waitFor(() => expect(client.post).toHaveBeenCalledWith('/v1/events/organisation-management', {
      registry_reference: 'GAC-2026',
      display_name: 'Gaborone Arts Collective',
      evidence_reference: 'registry-file-2026-12',
      organisation_type: 'event_organiser',
    }, { idempotencyKey: 'event-org-idempotency-key' }));
    expect(await screen.findByText('Submitted to Events organisation review.')).toBeInTheDocument();
    expect(client.get).toHaveBeenCalledWith('/v1/events/organisation-management?stage=mine');
  });
});
