import { useState } from 'react';
import { api } from '../api';
import { Notice } from '../ui';

// Sample accounts. They must also exist in database.sql so they work on staging and live.
const DEMO = [
  { role: 'Admin', username: 'admin', password: 'admin@123' },
  { role: 'Driver', username: '2026-0001', password: 'student@123' },
];

export default function Login({ onLogin }) {
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(e) {
    e.preventDefault();
    setError('');
    setBusy(true);
    try {
      onLogin(await api.login(username, password));
    } catch (err) {
      setError(err.message);
      setBusy(false);
    }
  }

  return (
    <main className="login">
      <div className="login-card">
        <h1 className="brand-big">ParkSlot</h1>
        <p className="muted">Reserve a campus parking slot before you arrive.</p>

        <form onSubmit={submit}>
          <div className="field">
            <label htmlFor="username">Username</label>
            <input id="username" value={username} autoComplete="username" required
                   onChange={(e) => setUsername(e.target.value)} />
          </div>
          <div className="field">
            <label htmlFor="password">Password</label>
            <input id="password" type="password" value={password} autoComplete="current-password" required
                   onChange={(e) => setPassword(e.target.value)} />
          </div>
          <Notice>{error}</Notice>
          <button className="btn btn-primary btn-wide" disabled={busy}>{busy ? 'Logging in…' : 'Log in'}</button>
        </form>

        <div className="demo">
          <p><strong>Demo accounts</strong> (sample data only)</p>
          <ul>
            {DEMO.map((d) => (
              <li key={d.username}>
                {d.role}: <code>{d.username}</code> / <code>{d.password}</code>{' '}
                <button type="button" className="link" onClick={() => { setUsername(d.username); setPassword(d.password); }}>
                  Fill in
                </button>
              </li>
            ))}
          </ul>
          <p className="muted">Drivers: 2026-0001 to 2026-0005, same password.</p>
        </div>
      </div>
    </main>
  );
}
