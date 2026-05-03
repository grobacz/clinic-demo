import { useState } from 'react';
import { FlaskConical, Loader2, ChevronDown, ChevronUp, AlertCircle, CheckCircle2, XCircle } from 'lucide-react';

const API_BASE = 'http://localhost:8082';

type Scenario = {
  id: string;
  name: string;
  description: string;
  requiresPhysician: boolean;
  requiresSlot: boolean;
  method: 'GET' | 'POST';
  endpoint: string;
  buildPayload: (physicianId: string, slotId: string) => Record<string, string> | null;
};

const SCENARIOS: Scenario[] = [
  {
    id: 'double-booking',
    name: 'Double Booking',
    description: 'Two sequential booking attempts for the same slot. The second should fail due to optimistic locking.',
    requiresPhysician: true,
    requiresSlot: true,
    method: 'POST',
    endpoint: '/api/simulation/double-booking',
    buildPayload: (physicianId, slotId) => ({ physicianId, slotId }),
  },
  {
    id: 'conflict-injection',
    name: 'Conflict Injection',
    description: 'Creates two overlapping slots and books both. A conflict should be detected.',
    requiresPhysician: true,
    requiresSlot: false,
    method: 'POST',
    endpoint: '/api/simulation/conflict-injection',
    buildPayload: (physicianId) => ({ physicianId }),
  },
  {
    id: 'dst-transition',
    name: 'DST Transition',
    description: 'Shows how the availability engine handles DST spring-forward gaps.',
    requiresPhysician: false,
    requiresSlot: false,
    method: 'GET',
    endpoint: '/api/simulation/dst-transition',
    buildPayload: () => null,
  },
  {
    id: 'idempotency-replay',
    name: 'Idempotency Replay',
    description: 'Same booking request sent 3 times with the same idempotency key.',
    requiresPhysician: true,
    requiresSlot: true,
    method: 'POST',
    endpoint: '/api/simulation/idempotency-replay',
    buildPayload: (physicianId, slotId) => ({ physicianId, slotId }),
  },
  {
    id: 'cross-client-race',
    name: 'Cross-Client Race',
    description: 'Simulates web and mobile clients booking the same slot simultaneously.',
    requiresPhysician: true,
    requiresSlot: true,
    method: 'POST',
    endpoint: '/api/simulation/cross-client-race',
    buildPayload: (physicianId, slotId) => ({ physicianId, slotId }),
  },
];

type SimulationPanelProps = {
  physicianId?: string;
  slotId?: string;
};

export default function SimulationPanel({ physicianId, slotId }: SimulationPanelProps) {
  const [isOpen, setIsOpen] = useState(false);
  const [loading, setLoading] = useState<string | null>(null);
  const [results, setResults] = useState<Record<string, any>>({});
  const [error, setError] = useState<string | null>(null);

  const runSimulation = async (scenario: Scenario) => {
    setLoading(scenario.id);
    setError(null);

    try {
      if (scenario.requiresPhysician && !physicianId) {
        setError('Physician ID is required for this simulation. Navigate to a physician calendar first.');
        return;
      }
      if (scenario.requiresSlot && !slotId) {
        setError('Slot ID is required for this simulation. Select a slot first.');
        return;
      }

      const url = `${API_BASE}${scenario.endpoint}`;
      const options: RequestInit = {
        method: scenario.method,
        headers: {
          'Content-Type': 'application/json',
        },
      };

      if (scenario.method === 'POST') {
        const payload = scenario.buildPayload(physicianId ?? '', slotId ?? '');
        options.body = JSON.stringify(payload);
      } else {
        const params = new URLSearchParams();
        const queryUrl = `${url}?${params.toString()}`;
        const response = await fetch(queryUrl);
        if (!response.ok) {
          throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        const data = await response.json();
        setResults((prev) => ({ ...prev, [scenario.id]: data }));
        return;
      }

      const response = await fetch(url, options);
      if (!response.ok) {
        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
      }

      const data = await response.json();
      setResults((prev) => ({ ...prev, [scenario.id]: data }));
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Simulation failed');
    } finally {
      setLoading(null);
    }
  };

  const renderResult = (data: unknown) => {
    if (!data || typeof data !== 'object') return null;
    const result = data as Record<string, any>;

    return (
      <div className="mt-4 p-4 bg-gray-50 rounded-lg border border-gray-200">
        {result.description && (
          <p className="text-sm text-gray-600 mb-2">{String(result.description)}</p>
        )}

        {result.summary && (
          <div className="mb-3 p-3 bg-white rounded border border-gray-200">
            <h4 className="text-sm font-semibold text-gray-700 mb-2">Summary</h4>
            <pre className="text-xs text-gray-600 overflow-auto">
              {JSON.stringify(result.summary, null, 2)}
            </pre>
          </div>
        )}

        {Array.isArray(result.results) && (
          <div className="space-y-2">
            <h4 className="text-sm font-semibold text-gray-700">Results</h4>
            {result.results.map((r: any, i: number) => {
              const item = r as Record<string, any>;
              return (
                <div key={i} className="p-2 bg-white rounded border border-gray-200">
                  <div className="flex items-center gap-2">
                    {item.status === 'success' ? (
                      <CheckCircle2 size={16} className="text-green-600" />
                    ) : item.status === 'failed' || item.status === 'optimistic_lock_failure' ? (
                      <XCircle size={16} className="text-red-600" />
                    ) : (
                      <AlertCircle size={16} className="text-yellow-600" />
                    )}
                    <span className="text-sm font-medium">
                      {item.status === 'success' ? 'Success' : item.status === 'failed' ? 'Failed' : String(item.status)}
                    </span>
                    {item.appointmentId && (
                      <span className="text-xs text-gray-500 ml-2">
                        ID: {String(item.appointmentId).slice(0, 8)}...
                      </span>
                    )}
                  </div>
                  {item.error && (
                    <p className="text-xs text-red-600 mt-1 ml-6">{String(item.error)}</p>
                  )}
                </div>
              );
            })}
          </div>
        )}

        {Array.isArray(result.slotExamples) && (
          <div className="space-y-2">
            <h4 className="text-sm font-semibold text-gray-700">Slot Examples</h4>
            {result.slotExamples.map((slot: any, i: number) => {
              const s = slot as Record<string, any>;
              return (
                <div key={i} className="p-2 bg-white rounded border border-gray-200">
                  <div className="flex items-center gap-2">
                    {s.exists ? (
                      <CheckCircle2 size={16} className="text-green-600" />
                    ) : (
                      <XCircle size={16} className="text-red-600" />
                    )}
                    <span className="text-sm font-medium">{String(s.type)}</span>
                  </div>
                  <p className="text-xs text-gray-600 mt-1 ml-6">{String(s.description)}</p>
                  <p className="text-xs text-gray-500 ml-6">Local: {String(s.localTime)}</p>
                  <p className="text-xs text-gray-500 ml-6">UTC: {String(s.utcTime)}</p>
                </div>
              );
            })}
          </div>
        )}

        {result.webClient && (
          <div className="grid grid-cols-2 gap-3 mt-3">
            <div className="p-3 bg-white rounded border border-gray-200">
              <h4 className="text-sm font-semibold text-gray-700 mb-2">Web Client</h4>
              <p className="text-xs text-gray-600">Status: {String(result.webClient.status)}</p>
              {result.webClient.appointmentId && (
                <p className="text-xs text-gray-500">ID: {String(result.webClient.appointmentId).slice(0, 8)}...</p>
              )}
              {result.webClient.error && (
                <p className="text-xs text-red-600 mt-1">{String(result.webClient.error)}</p>
              )}
            </div>
            <div className="p-3 bg-white rounded border border-gray-200">
              <h4 className="text-sm font-semibold text-gray-700 mb-2">Mobile Client</h4>
              <p className="text-xs text-gray-600">Status: {String(result.mobileClient.status)}</p>
              {result.mobileClient.appointmentId && (
                <p className="text-xs text-gray-500">ID: {String(result.mobileClient.appointmentId).slice(0, 8)}...</p>
              )}
              {result.mobileClient.error && (
                <p className="text-xs text-red-600 mt-1">{String(result.mobileClient.error)}</p>
              )}
            </div>
          </div>
        )}

        {typeof result.isIdempotent === 'boolean' && (
          <div className="mt-3 p-3 bg-white rounded border border-gray-200">
            <div className="flex items-center gap-2">
              {result.isIdempotent ? (
                <CheckCircle2 size={16} className="text-green-600" />
              ) : (
                <XCircle size={16} className="text-red-600" />
              )}
              <span className="text-sm font-medium">
                Idempotent: {result.isIdempotent ? 'Yes' : 'No'}
              </span>
            </div>
            <p className="text-xs text-gray-600 mt-1">
              Unique appointment IDs: {String(result.uniqueAppointmentIds)}
            </p>
          </div>
        )}
      </div>
    );
  };

  return (
    <div className="fixed bottom-4 right-4 z-50">
      <div className="bg-white rounded-xl shadow-2xl border border-gray-200 w-80 max-h-[80vh] overflow-hidden">
        <button
          onClick={() => setIsOpen(!isOpen)}
          className="w-full p-4 flex items-center justify-between bg-gradient-to-r from-purple-600 to-indigo-600 text-white hover:from-purple-700 hover:to-indigo-700 transition-all"
        >
          <div className="flex items-center gap-2">
            <FlaskConical size={20} />
            <span className="font-semibold">Simulation Panel</span>
          </div>
          {isOpen ? <ChevronDown size={20} /> : <ChevronUp size={20} />}
        </button>

        {isOpen && (
          <div className="p-4 overflow-y-auto max-h-[60vh]">
            {error && (
              <div className="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg flex items-start gap-2">
                <AlertCircle size={16} className="text-red-600 flex-shrink-0 mt-0.5" />
                <p className="text-sm text-red-700">{error}</p>
              </div>
            )}

            <div className="space-y-3">
              {SCENARIOS.map((scenario) => (
                <div key={scenario.id} className="border border-gray-200 rounded-lg overflow-hidden">
                  <button
                    onClick={() => runSimulation(scenario)}
                    disabled={loading !== null}
                    className="w-full p-3 text-left hover:bg-gray-50 transition-colors disabled:opacity-50"
                  >
                    <div className="flex items-center justify-between">
                      <span className="font-medium text-sm text-gray-800">{scenario.name}</span>
                      {loading === scenario.id && (
                        <Loader2 size={16} className="animate-spin text-purple-600" />
                      )}
                    </div>
                    <p className="text-xs text-gray-500 mt-1">{scenario.description}</p>
                  </button>

                  {results[scenario.id] && renderResult(results[scenario.id])}
                </div>
              ))}
            </div>

            <div className="mt-4 pt-4 border-t border-gray-200">
              <p className="text-xs text-gray-500">
                {physicianId ? (
                  <>Using physician: {physicianId.slice(0, 8)}...</>
                ) : (
                  <>Navigate to a physician calendar to enable physician-specific simulations.</>
                )}
              </p>
              {slotId && (
                <p className="text-xs text-gray-500 mt-1">
                  Selected slot: {slotId.slice(0, 8)}...
                </p>
              )}
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
