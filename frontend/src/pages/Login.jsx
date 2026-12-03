import { useState } from "react";
import { api } from "../api";

export default function Login({ onLogin }) {
  const [isRegister, setIsRegister] = useState(false);
  const [name, setName] = useState("");
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const [loading, setLoading] = useState(false);

  function switchMode() {
    setIsRegister(!isRegister);
    setError("");
    setMessage("");
  }

  async function handleSubmit(e) {
    e.preventDefault();
    setError("");
    setMessage("");
    setLoading(true);
    try {
      if (isRegister) {
        await api.post("/register.php", { name, username, password });
        setMessage("Registered! You can now log in.");
        setIsRegister(false);
        setPassword("");
      } else {
        // Ilisi ang endpoint kung lahi ang ngalan sa imong login file
        const res = await api.post("/login.php", { username, password });
        if (res.data.token) localStorage.setItem("token", res.data.token);
        if (onLogin) onLogin(res.data);
      }
    } catch (err) {
      setError(err.response?.data?.error || "Something went wrong. Check the API.");
    } finally {
      setLoading(false);
    }
  }

  return (
    <div style={{ maxWidth: 360, margin: "60px auto", padding: 16 }}>
      <h2>{isRegister ? "Create account" : "Log in"}</h2>
      <form onSubmit={handleSubmit} style={{ display: "grid", gap: 10 }}>
        {isRegister && (
          <input
            placeholder="Full name"
            value={name}
            onChange={(e) => setName(e.target.value)}
            required
          />
        )}
        <input
          placeholder="Username / Student ID (e.g. 2026-0001)"
          value={username}
          onChange={(e) => setUsername(e.target.value)}
          required
        />
        <input
          type="password"
          placeholder="Password (min 6 characters)"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          required
        />
        {error && <p style={{ color: "crimson", margin: 0 }}>{error}</p>}
        {message && <p style={{ color: "green", margin: 0 }}>{message}</p>}
        <button type="submit" disabled={loading}>
          {loading ? "Please wait..." : isRegister ? "Register" : "Log in"}
        </button>
      </form>
      <p onClick={switchMode} style={{ cursor: "pointer", marginTop: 14 }}>
        {isRegister ? "Naa na kay account? Log in" : "Wala pay account? Register"}
      </p>
    </div>
  );
}
