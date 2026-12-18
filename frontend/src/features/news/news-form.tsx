import { zodResolver } from '@hookform/resolvers/zod'
import { useForm } from 'react-hook-form'

import { Button } from '@/components/ui/button'
import { FormField } from '@/features/account/form-field'
import { newsErrorMessage } from '@/features/news/news-errors'
import {
  newsFormSchema,
  type News,
  type NewsFormValues,
} from '@/features/news/schemas'
import { useSaveNews } from '@/features/news/use-news'

export function NewsForm({
  news,
  onSaved,
}: {
  news?: News
  onSaved?: (saved: News) => void
}) {
  const save = useSaveNews(news?.id)
  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<NewsFormValues>({
    resolver: zodResolver(newsFormSchema),
    defaultValues: { title: news?.title ?? '', content: news?.content ?? '' },
  })

  return (
    <form
      onSubmit={handleSubmit((values) =>
        save.mutate(values, {
          onSuccess: (response) => {
            if (!news) reset({ title: '', content: '' })
            onSaved?.(response.data)
          },
        }),
      )}
      className="flex flex-col gap-3"
      noValidate
    >
      <FormField
        id="news-title"
        label="Titre"
        error={errors.title?.message}
        {...register('title')}
      />
      <FormField
        id="news-content"
        label="Contenu (texte brut)"
        error={errors.content?.message}
      >
        <textarea
          id="news-content"
          rows={8}
          aria-invalid={errors.content ? true : undefined}
          className="rounded-md border px-2 py-1.5"
          {...register('content')}
        />
      </FormField>
      {save.isError && (
        <p role="alert" className="text-destructive text-sm">
          {newsErrorMessage(save.error)}
        </p>
      )}
      <Button type="submit" disabled={save.isPending}>
        {news ? 'Enregistrer les modifications' : 'Créer l’actualité'}
      </Button>
    </form>
  )
}
