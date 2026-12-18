import type { ReactNode } from 'react'

import { Input } from '@/components/ui/input'

type FieldProps = {
  id: string
  label: string
  error?: string
  children?: ReactNode
} & React.ComponentProps<'input'>

export function FormField({
  id,
  label,
  error,
  children,
  ...inputProps
}: FieldProps) {
  return (
    <div className="flex flex-col gap-1.5">
      <label htmlFor={id} className="text-sm font-medium">
        {label}
      </label>
      {children ?? (
        <Input
          id={id}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${id}-error` : undefined}
          {...inputProps}
        />
      )}
      {error && (
        <p id={`${id}-error`} className="text-destructive text-sm">
          {error}
        </p>
      )}
    </div>
  )
}
