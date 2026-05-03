import { BrowserRouter as Router, Routes, Route } from 'react-router-dom';
import PhysicianList from './components/PhysicianList';
import PhysicianCalendar from './components/PhysicianCalendar';

function App() {
  return (
    <Router>
      <div className="min-h-screen bg-gray-50">
        <header className="bg-white border-b border-gray-200">
          <div className="max-w-7xl mx-auto px-4 py-4 flex items-center justify-between">
            <h1 className="text-xl font-bold text-gray-900 flex items-center gap-2">
              <span className="bg-blue-600 text-white p-1.5 rounded-lg">RC</span>
              Clinic Demo
            </h1>
            <div className="text-sm text-gray-500 font-medium">
              v1.0.0
            </div>
          </div>
        </header>

        <main className="max-w-7xl mx-auto py-8">
          <Routes>
            <Route path="/" element={<PhysicianList />} />
            <Route path="/physician/:id" element={<PhysicianCalendar />} />
          </Routes>
        </main>

        <footer className="max-w-7xl mx-auto px-4 py-8 border-t border-gray-200 text-center text-gray-400 text-sm">
          &copy; 2026 Clinic Demo. Reference Implementation.
        </footer>
      </div>
    </Router>
  );
}

export default App;
