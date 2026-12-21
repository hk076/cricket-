export function Skeleton({ className = '' }: { className?: string }) {
  return <div aria-hidden="true" className={`hk-skeleton ${className}`} />;
}

/** Generic page-level loading placeholder. */
export function PageSkeleton() {
  return (
    <div className="space-y-3" role="status" aria-label="Loading">
      <Skeleton className="h-40 w-full" />
      <div className="grid grid-cols-2 gap-3">
        <Skeleton className="h-20" />
        <Skeleton className="h-20" />
      </div>
      <Skeleton className="h-56 w-full" />
    </div>
  );
}
