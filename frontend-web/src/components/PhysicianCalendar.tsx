import { useState, type FormEvent } from 'react';
import { useParams, Link } from 'react-router-dom';
import { gql } from '@apollo/client/core';
import { useMutation, useQuery } from '@apollo/client/react';
import { ArrowLeft, Calendar as CalendarIcon, Clock, AlertCircle } from 'lucide-react';
import { useRealtimeUpdates } from '../hooks/useRealtimeUpdates';
import SimulationPanel from './SimulationPanel';

const GET_PHYSICIAN_DETAILS = gql`
  query GetPhysicianDetails {
    doctrinePhysicians(first: 100) {
      edges {
        node {
          id
          _id
          name
          timezone
        }
      }
    }
    doctrineAppointmentSlots(first: 100) {
      edges {
        node {
          id
          _id
          physicianId
          startTime
          endTime
          status
          version
        }
      }
    }
  }
`;

const BOOK_APPOINTMENT = gql`
  mutation BookAppointment($input: BookAppointmentInput!) {
    bookAppointment(input: $input) {
      id
      slotId
      patientName
    }
  }
`;

type Physician = {
  id: string;
  _id: string;
  name: string;
  timezone: string;
};

type Slot = {
  id: string;
  _id: string;
  physicianId: string;
  startTime: string;
  endTime: string;
  status: string;
  version: number;
};

type PhysicianDetailsData = {
  doctrinePhysicians: {
    edges: Array<{
      node: Physician;
    }>;
  };
  doctrineAppointmentSlots: {
    edges: Array<{
      node: Slot;
    }>;
  };
};

type BookingMutationData = {
  bookAppointment: {
    id: string;
    slotId: string;
    patientName: string;
  };
};

export default function PhysicianCalendar() {
  const { id } = useParams();
  const [selectedSlot, setSelectedSlot] = useState<Slot | null>(null);
  const [patientName, setPatientName] = useState('');
  const [patientEmail, setPatientEmail] = useState('');
  const [bookingError, setBookingError] = useState<string | null>(null);

  const { loading, error, data, refetch } = useQuery<PhysicianDetailsData>(GET_PHYSICIAN_DETAILS);

  const [bookAppointment, { loading: bookingLoading }] = useMutation(BOOK_APPOINTMENT);

  useRealtimeUpdates({
    physicianId: id ?? '',
    onEvent: () => refetch(),
    enabled: !!id,
  });

  if (loading) return <div className="p-8 text-center">Loading calendar...</div>;
  if (error) return <div className="p-8 text-center text-red-500">Error: {error.message}</div>;

  if (!data) return <div className="p-8 text-center">No calendar data found.</div>;

  const physician = data.doctrinePhysicians.edges
    .map((edge) => edge.node)
    .find((item) => item._id === id);
  if (!physician) return <div className="p-8 text-center">Physician not found.</div>;

  const slots = data.doctrineAppointmentSlots.edges
    .map((edge) => edge.node)
    .filter((slot) => slot.physicianId === physician._id);

  const handleBook = async (e: FormEvent) => {
    e.preventDefault();
    if (!selectedSlot) {
      return;
    }

    setBookingError(null);

    try {
      const result = await bookAppointment({
        variables: {
          input: {
            physicianId: physician.id,
            slotId: selectedSlot._id,
            patientName,
            patientEmail,
            idempotencyKey: crypto.randomUUID(),
            expectedVersion: selectedSlot.version,
          },
        },
      });
      const data = result.data as BookingMutationData | undefined;
      if (data?.bookAppointment?.id) {
        setSelectedSlot(null);
        setPatientName('');
        setPatientEmail('');
        refetch();
      }
    } catch (err: any) {
      const message = err.graphQLErrors?.[0]?.message ?? err.message;
      const versionMatch = message.match(/Current version: (\d+)/);
      if (versionMatch && selectedSlot) {
        setBookingError(`Slot was updated by another user. Please refresh and try again.`);
      } else {
        setBookingError(message);
      }
    }
  };

  return (
    <div className="max-w-4xl mx-auto p-6">
      <Link to="/" className="flex items-center text-blue-600 mb-6 hover:underline">
        <ArrowLeft size={20} className="mr-2" /> Back to Physicians
      </Link>

      <div className="bg-white p-6 rounded-xl shadow-md border border-gray-100 mb-8">
        <div className="flex items-center mb-4">
          <div className="bg-blue-100 p-3 rounded-lg mr-4">
            <CalendarIcon className="text-blue-600" size={28} />
          </div>
          <div>
            <h1 className="text-2xl font-bold">{physician.name}</h1>
            <p className="text-gray-500">{physician.timezone}</p>
          </div>
        </div>
      </div>

      <h2 className="text-xl font-semibold mb-4">Available Slots</h2>
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        {slots.length === 0 && <p className="text-gray-500 italic col-span-full">No slots available for today.</p>}
        {slots.map((slot) => (
          <button
            key={slot.id}
            disabled={slot.status !== 'free'}
            onClick={() => setSelectedSlot(slot)}
            className={`p-4 rounded-lg border text-left transition-all ${
              slot.status === 'free'
                ? 'bg-white border-gray-200 hover:border-blue-500 hover:ring-1 hover:ring-blue-500'
                : 'bg-gray-50 border-gray-100 opacity-60 cursor-not-allowed'
            }`}
          >
            <div className="flex items-center justify-between mb-2">
              <div className="flex items-center text-gray-700">
                <Clock size={16} className="mr-2" />
                <span className="font-medium">
                  {new Date(slot.startTime).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
                </span>
              </div>
              <span className={`text-xs px-2 py-1 rounded-full font-bold uppercase ${
                slot.status === 'free' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'
              }`}>
                {slot.status}
              </span>
            </div>
          </button>
        ))}
      </div>

      {selectedSlot && (
        <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50">
          <div className="bg-white rounded-xl max-w-md w-full p-6 shadow-2xl">
            <h3 className="text-xl font-bold mb-4">Book Appointment</h3>
            <p className="text-gray-600 mb-6">
              Booking for {new Date(selectedSlot.startTime).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })} with {physician.name}.
            </p>

            <form onSubmit={handleBook}>
              <div className="mb-4">
                <label className="block text-sm font-medium text-gray-700 mb-1">Patient Name</label>
                <input
                  required
                  type="text"
                  className="w-full p-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                  value={patientName}
                  onChange={(e) => setPatientName(e.target.value)}
                />
              </div>
              <div className="mb-6">
                <label className="block text-sm font-medium text-gray-700 mb-1">Email Address</label>
                <input
                  required
                  type="email"
                  className="w-full p-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                  value={patientEmail}
                  onChange={(e) => setPatientEmail(e.target.value)}
                />
              </div>

              {bookingError && (
                <div className="mb-6 p-3 bg-red-50 border border-red-200 rounded-md flex items-start text-red-700 text-sm">
                  <AlertCircle size={18} className="mr-2 flex-shrink-0" />
                  <span>{bookingError}</span>
                </div>
              )}

              <div className="flex gap-3">
                <button
                  type="button"
                  onClick={() => setSelectedSlot(null)}
                  className="flex-1 py-2 border border-gray-300 rounded-md hover:bg-gray-50"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={bookingLoading}
                  className="flex-1 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 disabled:opacity-50"
                >
                  {bookingLoading ? 'Booking...' : 'Confirm'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      <SimulationPanel physicianId={id} slotId={selectedSlot?._id} />
    </div>
  );
}
