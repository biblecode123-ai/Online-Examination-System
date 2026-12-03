import { ServerOff } from 'lucide-react';
import { ApiError } from '../lib/api';

/**
 * The backend answered, but has no such route. This is deliberately distinct
 * from a network failure (nothing listened) and from a 403 (the route exists
 * but this role is not allowed): only for a missing route can we tell the
 * member exactly which endpoint the server lacks.
 */
export function isRouteMissing(error: unknown): boolean {
  return (
    error instanceof ApiError &&
    (error.status === 404 || error.status === 405 || error.status === 501)
  );
}

/** Plain-text variant, for places that only render a string. */
export function routeUnavailableMessage(method: string, endpoint: string): string {
  return `Not available on this server: ${method} ${endpoint} is not implemented.`;
}

/**
 * Explains that a feature is unavailable because the backend route is missing,
 * naming the endpoint so it can be reported or implemented.
 */
export function RouteUnavailable({
  method = 'GET',
  endpoint,
  note,
}: {
  method?: string;
  endpoint: string;
  note?: string;
}) {
  return (
    <div
      className="notice-banner notice-warning"
      role="status"
      data-testid="route-unavailable"
      style={{ alignItems: 'flex-start' }}
    >
      <ServerOff size={18} style={{ flexShrink: 0, marginTop: 2 }} />
      <span>
        <strong>Not available on this server.</strong> The server does not
        implement <code>{method} {endpoint}</code>
        {note ? `, ${note}` : ''}. Nothing is wrong with your browser or your
        account — this backend route has to exist before the feature can work.
      </span>
    </div>
  );
}
