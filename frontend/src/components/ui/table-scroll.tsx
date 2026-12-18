import * as React from 'react'

import { cn } from '@/lib/utils'

/** Rend un tableau défilable horizontalement, focusable au clavier. */
function TableScroll({
  label,
  className,
  ...props
}: React.ComponentProps<'div'> & { label: string }) {
  return (
    <div
      role="region"
      aria-label={label}
      tabIndex={0}
      data-slot="table-scroll"
      className={cn(
        'w-full overflow-x-auto focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
        className,
      )}
      {...props}
    />
  )
}

export { TableScroll }
