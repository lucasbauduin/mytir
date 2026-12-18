import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { apiErrorMessage } from '@/features/account/api-error-message'
import { FormField } from '@/features/account/form-field'
import {
  clubSettingsFormSchema,
  type ClubSettings,
  type ClubSettingsFormValues,
} from '@/features/club/schemas'
import {
  useClubSettings,
  useSaveClubSettings,
} from '@/features/club/use-club-settings'

function ClubSettingsForm({ settings }: { settings: ClubSettings }) {
  const save = useSaveClubSettings()
  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<ClubSettingsFormValues>({
    resolver: zodResolver(clubSettingsFormSchema),
    defaultValues: {
      club_name: settings.club_name,
      address: settings.address ?? '',
      postal_code: settings.postal_code ?? '',
      city: settings.city ?? '',
      contact_email: settings.contact_email ?? '',
      phone: settings.phone ?? '',
    },
  })

  return (
    <form
      onSubmit={handleSubmit((values) => save.mutate(values))}
      className="flex flex-col gap-2"
      noValidate
    >
      <FormField
        id="club-name"
        label="Nom du club"
        error={errors.club_name?.message}
        {...register('club_name')}
      />
      <FormField
        id="club-address"
        label="Adresse"
        error={errors.address?.message}
        {...register('address')}
      />
      <FormField
        id="club-postal-code"
        label="Code postal"
        error={errors.postal_code?.message}
        {...register('postal_code')}
      />
      <FormField
        id="club-city"
        label="Ville"
        error={errors.city?.message}
        {...register('city')}
      />
      <FormField
        id="club-email"
        label="E-mail de contact"
        type="email"
        error={errors.contact_email?.message}
        {...register('contact_email')}
      />
      <FormField
        id="club-phone"
        label="Téléphone"
        type="tel"
        error={errors.phone?.message}
        {...register('phone')}
      />
      {save.isError && (
        <p role="alert" className="text-destructive text-sm">
          {apiErrorMessage(save.error)}
        </p>
      )}
      {save.isSuccess && <p role="status">Paramètres enregistrés.</p>}
      <Button type="submit" disabled={save.isPending}>
        Enregistrer
      </Button>
    </form>
  )
}

export function ClubSettingsManager() {
  const settings = useClubSettings()

  if (settings.isPending) return <p role="status">Chargement…</p>
  if (settings.isError) {
    return (
      <p role="alert" className="text-destructive text-sm">
        {apiErrorMessage(settings.error)}
      </p>
    )
  }

  return (
    <ClubSettingsForm
      key={settings.data.data.updated_at}
      settings={settings.data.data}
    />
  )
}
