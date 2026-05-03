import { gql } from '@apollo/client/core';
import { useQuery } from '@apollo/client/react';
import { Link } from 'react-router-dom';
import { User, ChevronRight } from 'lucide-react';

const GET_PHYSICIANS = gql`
  query GetPhysicians {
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
  }
`;

type Physician = {
  id: string;
  _id: string;
  name: string;
  timezone: string;
};

type PhysiciansData = {
  doctrinePhysicians: {
    edges: Array<{
      node: Physician;
    }>;
  };
};

export default function PhysicianList() {
  const { loading, error, data } = useQuery<PhysiciansData>(GET_PHYSICIANS);

  if (loading) return <div className="p-8 text-center">Loading physicians...</div>;
  if (error) return <div className="p-8 text-center text-red-500">Error loading physicians: {error.message}</div>;

  const physicians = data?.doctrinePhysicians.edges.map((edge) => edge.node) ?? [];

  return (
    <div className="max-w-2xl mx-auto p-6">
      <h1 className="text-3xl font-bold mb-8">Select a Physician</h1>
      <div className="grid gap-4">
        {physicians.map((physician) => (
          <Link
            key={physician.id}
            to={`/physician/${physician._id}`}
            className="flex items-center p-4 bg-white border border-gray-200 rounded-lg shadow-sm hover:border-blue-500 hover:ring-1 hover:ring-blue-500 transition-all"
          >
            <div className="bg-blue-100 p-3 rounded-full mr-4">
              <User className="text-blue-600" size={24} />
            </div>
            <div className="flex-1">
              <h2 className="text-xl font-semibold">{physician.name}</h2>
              <p className="text-gray-500 text-sm">{physician.timezone}</p>
            </div>
            <ChevronRight className="text-gray-400" />
          </Link>
        ))}
      </div>
    </div>
  );
}
