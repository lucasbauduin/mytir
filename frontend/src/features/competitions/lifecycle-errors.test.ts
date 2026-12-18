import { describe, expect, it } from 'vitest'

import { lifecycleErrorMessage } from '@/features/competitions/lifecycle-errors'
import { ApiError } from '@/services/api'

describe('erreurs de fin de compétition', () => {
  it.each([
    ['COMPETITION_FINISH_ATTENDANCE_INCOMPLETE', /présence/],
    ['COMPETITION_FINISH_RESULT_MISSING', /résultat/],
  ])('affiche le message du code %s', (code, expected) => {
    expect(lifecycleErrorMessage(new ApiError(422, 'x', { code }))).toMatch(
      expected,
    )
  })
})
