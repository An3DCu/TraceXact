import { useAbout } from "../../api/shop";
import { usePageTitle } from "../../components/pageTitle";
import styles from "../../components/Shop.module.css";
import { Waiting } from "../../components/Waiting";

export function AboutPage() {
  usePageTitle("About");
  const about = useAbout();

  return (
    <>
      <h1>About</h1>
      {about.isSuccess ? (
        <p className={styles.text}>{about.data}</p>
      ) : (
        <Waiting error={about.error} />
      )}
    </>
  );
}
