import { QueryClientProvider } from '@tanstack/react-query'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { AttendanceSheet } from '@/features/attendance/attendance-sheet'
import { SeriesParticipants } from '@/features/attendance/series-participants'
import { createQueryClient } from '@/lib/query-client'

function json(body: unknown, status = 200) {
  return Promise.resolve(
    new Response(JSON.stringify(body), {
      status,
      headers: { 'Content-Type': 'application/json' },
    }),
  )
}

const participants = {
  data: [
    {
      registration_id: 'r1',
      attendance_status: 'NOT_RECORDED',
      competitor: {
        id: 'u1',
        first_name: 'Paul',
        last_name: 'Abel',
        license_number: 'L123',
      },
    },
  ],
  meta: { attendance_open: true },
}

function wrap(node: React.ReactNode) {
  return render(
    <QueryClientProvider client={createQueryClient()}>
      <MemoryRouter>{node}</MemoryRouter>
    </QueryClientProvider>,
  )
}

describe('présences', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('envoie la présence choisie', async () => {
    const fetchMock = vi.fn<typeof fetch>((input, init) => {
      const url = String(input)
      if (init?.method === 'PATCH') {
        return json({
          data: { registration_id: 'r1', attendance_status: 'PRESENT' },
        })
      }
      if (url.includes('csrf'))
        return Promise.resolve(new Response(null, { status: 204 }))
      return json(participants)
    })
    vi.stubGlobal('fetch', fetchMock)
    const user = userEvent.setup()
    wrap(<SeriesParticipants seriesId="s1" sheetAvailable />)
    await user.click(
      screen.getByRole('button', { name: 'Participants et présence' }),
    )
    await user.selectOptions(
      await screen.findByLabelText('Présence de Paul Abel'),
      'PRESENT',
    )
    const patch = fetchMock.mock.calls.find(
      ([, init]) => init?.method === 'PATCH',
    )
    expect(String(patch?.[0])).toContain('/registrations/r1/attendance')
    expect(patch?.[1]?.body).toBe(
      JSON.stringify({ attendance_status: 'PRESENT' }),
    )
  })

  it('désactive la saisie hors clôture des inscriptions', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json({ ...participants, meta: { attendance_open: false } }),
      ),
    )
    const user = userEvent.setup()
    wrap(<SeriesParticipants seriesId="s1" sheetAvailable={false} />)
    await user.click(
      screen.getByRole('button', { name: 'Participants et présence' }),
    )
    expect(await screen.findByLabelText('Présence de Paul Abel')).toBeDisabled()
  })

  it('affiche le message du code métier pour une saisie refusée', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>((_input, init) =>
        init?.method === 'PATCH'
          ? json({ message: 'x', code: 'ATTENDANCE_RESULT_EXISTS' }, 422)
          : json(participants),
      ),
    )
    const user = userEvent.setup()
    wrap(<SeriesParticipants seriesId="s1" sheetAvailable />)
    await user.click(
      screen.getByRole('button', { name: 'Participants et présence' }),
    )
    await user.selectOptions(
      await screen.findByLabelText('Présence de Paul Abel'),
      'ABSENT',
    )
    expect(await screen.findByText(/un résultat existe/i)).toBeInTheDocument()
  })

  it('rend la feuille d’émargement imprimable', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json({
          data: {
            competition: { id: 'c1', name: 'Open' },
            discipline: { id: 'd1', name: 'Carabine' },
            series: {
              id: 's1',
              date: '2027-03-06',
              start_time: '09:00',
              end_time: '10:00',
            },
            participants: [
              { last_name: 'Abel', first_name: 'Paul', license_number: 'L123' },
            ],
          },
        }),
      ),
    )
    wrap(<AttendanceSheet seriesId="s1" />)
    expect(await screen.findByText('Abel')).toBeInTheDocument()
    expect(screen.getByText('L123')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Imprimer' })).toBeInTheDocument()
    expect(
      screen.getByRole('columnheader', { name: 'Signature / présence' }),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('region', { name: 'Participants de la série' }),
    ).toHaveAttribute('tabindex', '0')
    expect(screen.getByText(/Carabine · /)).toBeInTheDocument()
  })

  it('signale une feuille indisponible', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() =>
        json(
          {
            message: 'Cette série est annulée.',
            code: 'ATTENDANCE_SHEET_NOT_AVAILABLE',
          },
          422,
        ),
      ),
    )
    wrap(<AttendanceSheet seriesId="s1" />)
    expect(await screen.findByRole('alert')).toBeInTheDocument()
    expect(screen.queryByRole('table')).not.toBeInTheDocument()
  })

  it('saisit puis corrige le score d’un présent', async () => {
    const present = {
      ...participants,
      data: [
        {
          ...participants.data[0],
          attendance_status: 'PRESENT',
          result: { score: '10.00', updated_at: '2027-03-06T10:00:00+00:00' },
        },
      ],
      meta: { attendance_open: true, result_open: true },
    }
    const fetchMock = vi.fn<typeof fetch>((input, init) => {
      if (init?.method === 'PUT') {
        return json({
          data: {
            registration_id: 'r1',
            score: '12.50',
            updated_at: '2027-03-06T11:00:00+00:00',
          },
        })
      }
      if (String(input).includes('csrf'))
        return Promise.resolve(new Response(null, { status: 204 }))
      return json(present)
    })
    vi.stubGlobal('fetch', fetchMock)
    const user = userEvent.setup()
    wrap(<SeriesParticipants seriesId="s1" sheetAvailable={false} />)
    await user.click(
      screen.getByRole('button', { name: 'Participants et présence' }),
    )
    const input = await screen.findByLabelText('Score de Paul Abel')
    await user.clear(input)
    await user.type(input, '12,5')
    await user.click(
      screen.getByRole('button', { name: /Corriger.*score de Paul Abel/ }),
    )
    const put = fetchMock.mock.calls.find(([, init]) => init?.method === 'PUT')
    expect(String(put?.[0])).toContain('/registrations/r1/result')
    expect(put?.[1]?.body).toBe(JSON.stringify({ score: '12.5' }))
  })

  it('refuse un score invalide sans appel API et affiche le code métier', async () => {
    const present = {
      ...participants,
      data: [{ ...participants.data[0], attendance_status: 'PRESENT' }],
      meta: { attendance_open: true, result_open: true },
    }
    const fetchMock = vi.fn<typeof fetch>((input, init) => {
      if (init?.method === 'PUT')
        return json({ message: 'x', code: 'RESULT_COMPETITION_FINISHED' }, 422)
      if (String(input).includes('csrf'))
        return Promise.resolve(new Response(null, { status: 204 }))
      return json(present)
    })
    vi.stubGlobal('fetch', fetchMock)
    const user = userEvent.setup()
    wrap(<SeriesParticipants seriesId="s1" sheetAvailable={false} />)
    await user.click(
      screen.getByRole('button', { name: 'Participants et présence' }),
    )
    const input = await screen.findByLabelText('Score de Paul Abel')
    await user.type(input, '-3')
    await user.click(screen.getByRole('button', { name: /Enregistrer/ }))
    expect(await screen.findByText(/score invalide/i)).toBeInTheDocument()
    expect(fetchMock.mock.calls.some(([, i]) => i?.method === 'PUT')).toBe(
      false,
    )

    await user.clear(input)
    await user.type(input, '5')
    await user.click(screen.getByRole('button', { name: /Enregistrer/ }))
    expect(await screen.findByText(/résultats sont figés/i)).toBeInTheDocument()
  })

  it('désactive la saisie du score hors clôture', async () => {
    const present = {
      ...participants,
      data: [{ ...participants.data[0], attendance_status: 'PRESENT' }],
      meta: { attendance_open: false, result_open: false },
    }
    vi.stubGlobal(
      'fetch',
      vi.fn<typeof fetch>(() => json(present)),
    )
    const user = userEvent.setup()
    wrap(<SeriesParticipants seriesId="s1" sheetAvailable={false} />)
    await user.click(
      screen.getByRole('button', { name: 'Participants et présence' }),
    )
    expect(await screen.findByLabelText('Score de Paul Abel')).toBeDisabled()
  })
})
