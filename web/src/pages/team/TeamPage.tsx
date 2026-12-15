import { useTeam } from "../../api/shop";
import { usePageTitle } from "../../components/pageTitle";
import styles from "../../components/Shop.module.css";
import { Waiting } from "../../components/Waiting";

export function TeamPage() {
  usePageTitle("Team");
  const team = useTeam();

  return (
    <>
      <h1>Team</h1>
      <p>These are the people at the bench. They&apos;re made up too.</p>
      {!team.isSuccess ? (
        <Waiting error={team.error} />
      ) : team.data.length === 0 ? (
        <p>There&apos;s no one on the team yet.</p>
      ) : (
        <ul className={`${styles.grid ?? ""} ${styles.pairs ?? ""}`}>
          {team.data.map((member) => (
            <li key={member.id} className={styles.card}>
              <p className={styles.name}>{member.name}</p>
              <p className={`${styles.name ?? ""} ${styles.quiet ?? ""}`}>
                {member.job}
              </p>
              <p className={styles.text}>{member.about}</p>
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
