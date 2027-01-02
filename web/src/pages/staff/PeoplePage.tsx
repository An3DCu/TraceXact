import { useState } from "react";
import type { Account } from "../../api/account";
import {
  useAddStaff,
  useBringBack,
  usePeople,
  useRemoveStaff,
} from "../../api/people";
import { ApiError } from "../../api/problem";
import { AskFirst } from "../../components/AskFirst";
import { Field } from "../../components/form/Field";
import { FormLine } from "../../components/form/FormLine";
import formStyles from "../../components/form/Form.module.css";
import { problemFor, takenLine, text } from "../../components/form/forms";
import { usePageTitle } from "../../components/pageTitle";
import { StaffOnly } from "../../components/StaffOnly";
import { Waiting } from "../../components/Waiting";
import styles from "./PeoplePage.module.css";

export function PeoplePage() {
  return (
    <StaffOnly onlyAdmin>
      <People />
    </StaffOnly>
  );
}

function People() {
  usePageTitle("People");
  const people = usePeople();
  const remove = useRemoveStaff();
  const add = useAddStaff();
  const back = useBringBack();
  const [news, setNews] = useState("");

  /** This function takes the lines of every older press away. */
  function clear() {
    setNews("");

    for (const change of [remove, add, back]) {
      // A change still on its way keeps its answer.
      if (!change.isPending) {
        change.reset();
      }
    }
  }

  return (
    <>
      <h1>People</h1>
      {/* A screen reader reads each new line out. */}
      <p role="status" className={styles.news}>
        {news}
      </p>
      {people.data === undefined ? (
        <Waiting error={people.error} />
      ) : (
        <FormLine
          error={people.error ?? (wasLate(remove.error) ? null : remove.error)}
        />
      )}
      {people.data?.length === 0 && people.error === null ? (
        <p>There&apos;s no one on the staff.</p>
      ) : null}
      {people.data === undefined ? null : (
        <ul className={styles.people}>
          {people.data.map((person) => (
            <Person
              key={person.id}
              person={person}
              isPending={remove.isPending}
              onAsk={clear}
              onRemove={(close) => {
                clear();
                remove.mutate(person.id, {
                  onSuccess: () => {
                    setNews(`${person.name} is a customer now.`);
                  },
                  onError: (error) => {
                    if (wasLate(error)) {
                      setNews(`${person.name} isn't on the staff any longer.`);
                    }
                  },
                  onSettled: close,
                });
              }}
            />
          ))}
        </ul>
      )}
      <NewAccount add={add} onSend={clear} onNews={setNews} />
      <FormerStaff back={back} onSend={clear} onNews={setNews} />
    </>
  );
}

/** This function says whether the person had already left the staff. */
function wasLate(error: unknown): boolean {
  return error instanceof ApiError && error.status === 404;
}

function Person({
  person,
  isPending,
  onAsk,
  onRemove,
}: {
  person: Account;
  isPending: boolean;
  onAsk: () => void;
  onRemove: (close: () => void) => void;
}) {
  const nameId = `person-${person.id}`;

  return (
    <li className={styles.person}>
      <div id={nameId} className={styles.who}>
        <p>{person.name}</p>
        <p className={styles.quiet}>{person.email}</p>
      </div>
      <AskFirst
        label="Remove"
        describedBy={nameId}
        question={`Remove ${person.name} from the staff? They become a customer.`}
        isLight
        className={styles.question}
        isPending={isPending}
        onAsk={onAsk}
        onYes={onRemove}
      />
    </li>
  );
}

interface FormProps {
  /** It runs before the form goes out. */
  onSend: () => void;
  /** It gets the line that says what happened. */
  onNews: (line: string) => void;
}

function NewAccount({
  add,
  onSend,
  onNews,
}: FormProps & { add: ReturnType<typeof useAddStaff> }) {
  const taken = takenLine(add.error);

  return (
    <form
      className={formStyles.form}
      noValidate
      aria-labelledby="new-account"
      onSubmit={(event) => {
        event.preventDefault();
        const form = event.currentTarget;
        onSend();
        add.mutate(
          {
            name: text(form, "name"),
            email: text(form, "email"),
            password: text(form, "password"),
          },
          {
            onSuccess: (person) => {
              form.reset();
              onNews(`${person.name} is on the staff now.`);
            },
          },
        );
      }}
    >
      <h2 id="new-account" className={styles.title}>
        Make a staff account
      </h2>
      <Field
        form="new"
        name="name"
        label="Name"
        type="text"
        autoComplete="off"
        problem={problemFor(add.error, "name")}
      />
      <Field
        form="new"
        name="email"
        label="Email"
        type="email"
        autoComplete="off"
        problem={taken ?? problemFor(add.error, "email")}
      />
      {/* The admin reads the password out. It shows as text. */}
      <Field
        form="new"
        name="password"
        label="First password"
        type="text"
        autoComplete="off"
        isVerbatim
        hint="Use at least 8 characters. Tell them this password yourself."
        problem={problemFor(add.error, "password")}
      />
      <FormLine error={taken === undefined ? add.error : null} />
      <button
        type="submit"
        className={formStyles.button}
        disabled={add.isPending}
      >
        Make the account
      </button>
    </form>
  );
}

function FormerStaff({
  back,
  onSend,
  onNews,
}: FormProps & { back: ReturnType<typeof useBringBack> }) {
  return (
    <form
      className={formStyles.form}
      noValidate
      aria-labelledby="former-staff"
      onSubmit={(event) => {
        event.preventDefault();
        const form = event.currentTarget;
        onSend();
        back.mutate(text(form, "email"), {
          onSuccess: (person) => {
            form.reset();
            onNews(`${person.name} is on the staff now.`);
          },
        });
      }}
    >
      <h2 id="former-staff" className={styles.title}>
        Bring someone back to the staff
      </h2>
      <Field
        form="former"
        name="email"
        label="Email"
        type="email"
        autoComplete="off"
        problem={problemFor(back.error, "email")}
      />
      <FormLine error={back.error} />
      <button
        type="submit"
        className={formStyles.button}
        disabled={back.isPending}
      >
        Bring them back
      </button>
    </form>
  );
}
