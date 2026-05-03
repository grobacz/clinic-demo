import { useEffect, useRef, useCallback } from 'react';
import client from '../apollo-client';

type SseEvent = {
  type: string;
  payload: Record<string, unknown>;
};

type UseRealtimeUpdatesOptions = {
  physicianId: string;
  onEvent?: (event: SseEvent) => void;
  enabled?: boolean;
};

export function useRealtimeUpdates({
  physicianId,
  onEvent,
  enabled = true,
}: UseRealtimeUpdatesOptions) {
  const sseRef = useRef<EventSource | null>(null);
  const reconnectTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const reconnectAttemptsRef = useRef(0);
  const maxReconnectAttempts = 5;

  const connect = useCallback(() => {
    if (!enabled || !physicianId) return;

    const sse = new EventSource(`http://localhost:8082/events/${physicianId}`);
    sseRef.current = sse;

    sse.addEventListener('SLOT_BOOKED', (e: Event) => {
      const event = JSON.parse((e as MessageEvent).data) as Record<string, unknown>;
      onEvent?.({ type: 'SLOT_BOOKED', payload: event });
      client.refetchQueries({ include: 'active' });
    });

    sse.addEventListener('SLOT_CANCELLED', (e: Event) => {
      const event = JSON.parse((e as MessageEvent).data) as Record<string, unknown>;
      onEvent?.({ type: 'SLOT_CANCELLED', payload: event });
      client.refetchQueries({ include: 'active' });
    });

    sse.addEventListener('CONFLICT_DETECTED', (e: Event) => {
      const event = JSON.parse((e as MessageEvent).data) as Record<string, unknown>;
      onEvent?.({ type: 'CONFLICT_DETECTED', payload: event });
      client.refetchQueries({ include: 'active' });
    });

    sse.onerror = () => {
      sse.close();
      sseRef.current = null;

      if (reconnectAttemptsRef.current < maxReconnectAttempts) {
        const delay = Math.min(1000 * 2 ** reconnectAttemptsRef.current, 10000);
        reconnectTimeoutRef.current = setTimeout(() => {
          reconnectAttemptsRef.current += 1;
          connect();
        }, delay);
      }
    };

    reconnectAttemptsRef.current = 0;
  }, [physicianId, enabled, onEvent]);

  const disconnect = useCallback(() => {
    if (reconnectTimeoutRef.current) {
      clearTimeout(reconnectTimeoutRef.current);
      reconnectTimeoutRef.current = null;
    }
    if (sseRef.current) {
      sseRef.current.close();
      sseRef.current = null;
    }
    reconnectAttemptsRef.current = 0;
  }, []);

  useEffect(() => {
    if (enabled) {
      connect();
    } else {
      disconnect();
    }

    return () => {
      disconnect();
    };
  }, [enabled, connect, disconnect]);

  return { connect, disconnect };
}
