import { useEffect, useState } from 'react';
import { api, onUnauthorized } from './api';
import { slotsCfg, vehiclesCfg, usersCfg } from './config';
import Login from './pages/Login';
import ResourcePage from './pages/ResourcePage';
import Lot from './pages/Lot';
import Reservations from './pages/Reservations';
import Settings from './pages/Settings';
import Account from './pages/Account';
import './styles.css';

// Role guard: a page is shown (menu AND content) only if the user's role is listed here.
// The PHP API checks the role again, so this is for a clean screen, not for security.
const PAGES = [
  { id: 'lot',          label: 'Parking lot',  roles: ['driver', 'admin'] },
  { id: 'reservations', label: 'Reservations', roles: ['driver', 'admin'] },
  { id: 'vehicles',     label: 'Vehicles',     roles: ['driver', 'admin'] },
  { id: 'slots',        label: 'Slots',        roles: ['admin'] },
  { id: 'users',        label: 'Users',        roles: ['admin'] },
  { id: 'settings',     label: 'Settings',     roles: ['admin'] },
  { id: 'account',      label: 'My account',   roles: ['driver', 'admin'] },
];

export default function App() {
  const [user, setUser] = useState(undefined);   // undefined = still checking, null = logged out
  const [page, setPage] = useState(() => window.location.hash.slice(1) || 'lot');

  // New tab / fresh open: login first. Refresh in the same tab after login: stay logged in.
  useEffect(() => {
    onUnauthorized(() => setUser(null));
    if (sessionStorage.getItem('kp_in') === '1') {
      api.me().then(setUser).catch(() => setUser(null));
    } else {
      api.logout().catch(() => {}).finally(() => setUser(null));
    }
  }, []);

  useEffect(() => {
    const onHash = () => setPage(window.location.hash.slice(1) || 'lot');
    window.addEventListener('hashchange', onHash);
    return () => window.removeEventListener('hashchange', onHash);
  }, []);

  async function logout() {
    try { await api.logout(); } catch { /* the cookie is gone anyway */ }
    sessionStorage.removeItem('kp_in');
    setUser(null);
    window.location.hash = '';
  }

  if (user === undefined) return <p className="center-note">Loading…</p>;
  if (!user) return (
    <Login onLogin={(u) => {
      sessionStorage.setItem('kp_in', '1');
      setUser(u);
      window.location.hash = '';
    }} />
  );

  const allowed = PAGES.filter((p) => p.roles.includes(user.role));
  const current = allowed.find((p) => p.id === page) || allowed[0];

  return (
    <>
      <header className="topbar">
        <div className="topbar-inner">
          <span className="brand">KamotePark</span>
          <nav aria-label="Main">
            {allowed.map((p) => (
              <a key={p.id} href={`#${p.id}`} aria-current={p.id === current.id ? 'page' : undefined}>{p.label}</a>
            ))}
          </nav>
          <div className="who">
            <span>{user.name} <small>({user.role === 'admin' ? 'Admin' : 'Driver'})</small></span>
            <button className="btn btn-small btn-light" onClick={logout}>Log out</button>
          </div>
        </div>
        <div className="centerline" aria-hidden="true" />
      </header>

      <main className="content">
        {current.id === 'lot' && <Lot user={user} />}
        {current.id === 'reservations' && <Reservations user={user} />}
        {current.id === 'vehicles' && <ResourcePage user={user} cfg={vehiclesCfg} />}
        {current.id === 'slots' && <ResourcePage user={user} cfg={slotsCfg} />}
        {current.id === 'users' && <ResourcePage user={user} cfg={usersCfg} />}
        {current.id === 'settings' && <Settings />}
        {current.id === 'account' && <Account user={user} onUser={setUser} />}
      </main>
    </>
  );
}