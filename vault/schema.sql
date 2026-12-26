-- public.conservatory_intents
-- Checked-in DDL matching the live table in the Parlour Supabase project.
-- Apply only on a fresh database. Production already has this table.

create extension if not exists pgcrypto;

create table if not exists public.conservatory_intents (
  id uuid primary key default gen_random_uuid(),
  created_at timestamptz not null default now(),
  name text not null,
  email text not null,
  intent text not null,
  source_path text,
  ip_hash text,
  welcome_email_sent_at timestamptz,
  status text not null default 'waitlist',
  constraint conservatory_intents_name_len
    check (char_length(name) between 1 and 120),
  constraint conservatory_intents_email_len
    check (char_length(email) between 3 and 254),
  constraint conservatory_intents_intent_len
    check (char_length(intent) between 10 and 3000),
  constraint conservatory_intents_status_check
    check (status in ('waitlist', 'invited', 'enrolled', 'archived'))
);

create unique index if not exists conservatory_intents_email_lower_uidx
  on public.conservatory_intents (lower(email));

create index if not exists conservatory_intents_ip_hash_created_at_idx
  on public.conservatory_intents (ip_hash, created_at desc);

alter table public.conservatory_intents enable row level security;

revoke all on table public.conservatory_intents from anon, authenticated;
