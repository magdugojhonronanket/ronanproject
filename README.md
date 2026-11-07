## My system: Parking Reservation System

**Developer:** Jhon Ronan Ket Magdugo (3C)

### The problem in my own words
Students and staff do not know which parking slots are free, so they
compete for the same slot. Sometimes two people think they own the same
slot. My system shows all slots, lets a user reserve a free one, and
does not allow a slot to be reserved twice.

### Roles
| Role | What they can do |
| --- | --- |
| Admin | Add a new parking slot |
| User | See slots, reserve a free slot, cancel own reservation |

### Resources (my database tables)
| Resource | Fields |
| --- | --- |
| users | id, name, email, password_hash, role |
| spaces | id, label, location, status |
| reservations | id, user_id, space_id, status |

### Key feature
The system blocks a reservation if the slot is already reserved. This is
checked in PHP because someone can call the API directly and skip the
React page, so React alone is not safe.

### Rules (who can do what)
- Only the admin can add a new slot.
- Only a logged-in user can reserve a slot, and only a free one.
- A user can cancel only their own reservation.