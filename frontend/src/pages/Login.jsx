import { useState } from 'react';
import { api } from '../api';
import { Notice } from '../ui';

export default function Login({ onLogin }) {
  const [isRegister, setIsRegister] = useState(false);
  const [name, setName] = useState('');
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  function switchMode() {
    setIsRegister(!isRegister);
    setError('');
  }

  async function submit(e) {
    e.preventDefault();
    setError('');
    setBusy(true);
    try {
      // both calls return the logged-in user, so App.jsx can go straight into the app
      const user = isRegister
        ? await api.register(name, username, password)
        : await api.login(username, password);
      onLogin(user);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="login">
      <div className="login-card">
        <h1 className="brand brand-big">ParkSlot</h1>
        <p className="muted">{isRegister ? 'Create a driver account' : 'Log in to reserve a parking slot'}</p>

        <form onSubmit={submit}>
          {isRegister && (
            <div className="field">
              <label htmlFor="name">Full name</label>
              <input id="name" value={name} onChange={(e) => setName(e.target.value)} required maxLength={100} />
            </div>
          )}
          <div className="field">
            <label htmlFor="username">Username</label>
            <input id="username" value={username} onChange={(e) => setUsername(e.target.value)}
                   required autoComplete="username" />
          </div>
          <div className="field">
            <label htmlFor="password">Password</label>
            <input id="password" type="password" value={password} onChange={(e) => setPassword(e.target.value)}
                   required minLength={isRegister ? 8 : undefined}
                   autoComplete={isRegister ? 'new-password' : 'current-password'} />
            {isRegister && <small>At least 8 characters</small>}
          </div>

          {error && <Notice>{error}</Notice>}

          <button className="btn btn-primary btn-wide" type="submit" disabled={busy}>
            {busy ? 'Please wait…' : isRegister ? 'Register' : 'Log in'}
          </button>
        </form>

        <p>
          <button type="button" className="link" onClick={switchMode}>
            {isRegister ? 'Already have an account? Log in' : 'No account yet? Register'}
          </button>
        </p>
      </div>
    </div>
  );
}