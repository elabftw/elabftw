import Translate, {translate} from '@docusaurus/Translate';
import React, {useEffect, type ReactNode} from 'react';
import Link from '@docusaurus/Link';
import {
  useDocsPreferredVersion,
  useLatestVersion,
} from '@docusaurus/plugin-content-docs/client';
import Details from '@theme/Details';
import {useLocation} from '@docusaurus/router';
import styles from './styles.module.css';

function DocLink({docId, children}: {docId: string; children: ReactNode}): ReactNode {
  const latestVersion = useLatestVersion(undefined);
  const {preferredVersion} = useDocsPreferredVersion();
  const version = preferredVersion ?? latestVersion;
  const doc = version.docs.find(candidate => candidate.id === docId);

  if (!doc) {
    throw new Error(
      `Documentation page "${docId}" does not exist in version "${version.name}".`,
    );
  }

  return <Link to={doc.path}>{children}</Link>;
}

type FAQItem = {
  id: string;
  question: string;
  answer: ReactNode;
};

const FAQ: FAQItem[] = [
  {
     id: "why-use-elabftw",
     question: translate({message: "Why use eLabFTW?"}),
     answer: (
      <>
        <ul>
          <li>
            <strong><Translate>It's free and open source software</Translate></strong>
          </li>
          <li>
            <Translate>It improves the value of your experiments by allowing you to keep a good track of it</Translate>
          </li>
          <li><Translate>It makes searching your data as easy as a google search</Translate></li>
          <li><Translate>Everything can be organized in your lab</Translate></li>
          <li><Translate>It makes it easy to share information between co-workers or collaborators</Translate></li>
          <li><Translate>It is simple to install and to keep up to date</Translate></li>
          <li>
            <strong><Translate>It works for Windows, Mac OS X, Linux, BSD, Solaris, etc…</Translate></strong>
          </li>
          <li>
            <Translate>Protected access with login/password (password is very securely stored as salted SHA-512 sum)</Translate>
          </li>
          <li><Translate>It can be used by multiple users at the same time</Translate></li>
          <li>
            <strong><Translate>It can be used by multiple teams</Translate></strong>
          </li>
          <li><Translate>You can have templates for experiments you do often</Translate></li>
          <li>
            <strong><Translate>You can export an experiment as a PDF</Translate></strong>
          </li>
          <li>
            <strong><Translate>You can timestamp an experiment so it is legally strong</Translate></strong>
          </li>
          <li><Translate>You can export one or several experiments as a ZIP archive</Translate></li>
          <li><Translate>You can duplicate experiments in one click</Translate></li>
          <li><Translate>There is advanced search capabilities</Translate></li>
          <li><Translate>You can write in Markdown</Translate></li>
          <li><Translate>The tagging system allows you to keep track of family of experiments</Translate></li>
          <li><Translate>Experiments can have color coded statuses (that you can edit at will)</Translate></li>
          <li>
            <Translate>You can link an experiment with an item from the database to retrieve in a click the plasmid/sirna/antibody/chemical you used</Translate>
          </li>
          <li>
            <Translate>And it works the other way around, you can find all experiments done with a particular item from the database!</Translate>
          </li>
          <li>blockchain blockchain blockchain</li>
          <li><Translate>There is a locking mechanism preventing further edition</Translate></li>
          <li><Translate>You can comment on an experiment (if it's not your experiment)</Translate></li>
          <li><Translate>You can import your old database stored in an excel file</Translate></li>
          <li><Translate>You can use it in your language</Translate></li>
          <li>
            <DocLink docId="usage/user-guide/intro"><Translate>and much more…</Translate></DocLink>
          </li>
        </ul>
        <p>
          <Translate>You also have to consider the fact that installing eLabFTW on your own server means that no one will be able to snoop on your data. If you have ever used Evernote or basically any online ELN that says «Free», read carefully the privacy policy, you might be surprised what they allow themselves to do under the cover of «to improve your experience»…</Translate>
        </p>
      </>
    ),
  },
  {
    id: "what-about-patents-and-intellectual-property",
    question: translate({message: "What about patents and intellectual property?"}),
    answer: translate({message: "eLabFTW allows legally-binding timestamping of your experiments. With just one click of a mouse, you can timestamp your work. There are currently two strategies available for timestamping: Trusted Timestamping (RFC3161) and Blockchain Timestamping."}),
  },
  {
    id: "is-this-system-stable-can-i-trust-my-data-with-it",
    question: translate({message: "Is this system stable? Can I trust my data with it?"}),
    answer: (
      <>
        <p>
          <Translate>Yes. It is used in numerous research centers all over the world since more than a decade now and if an issue is found it is quickly reported and fixed.</Translate>
        </p>
        <p>
          <Translate>However, having an automated</Translate> <DocLink docId="install/backups"><Translate>backup</Translate></DocLink> <Translate>strategy is mandatory in order to be sure</Translate> <strong><Translate>nothing will be lost</Translate></strong>.
        </p>
        <p><Translate>Being able to do backups is yet another advantage over paper (you can't backup paper!).</Translate></p>
      </>
    ),
  },
  {
    id: "who-else-is-using-it",
    question: translate({message: "Who else is using it?"}),
    answer: (
      <>
        <p>
          <Translate>We do not maintain a list of institutions using it anymore. There are just too many. Consider that there are thousands of eLabFTW instances worldwide.</Translate>
        </p>
        <p>
          <Translate>In France, it's the ELN of choice for the CNRS, the 1st largest research organization in Europe, along with many other universities and research institutes. It is also useful to startups and companies. You'll also find a lot of instances in German institutions, along with many other countries all around the world.</Translate>
        </p>
      </>
    ),
  },
  {
    id: "is-the-data-encrypted",
    question: translate({message: "Is the data encrypted?"}),
    answer: (
     <>
        <p>
          <Translate>The data is encrypted when travelling from your browser to the server with the highest quality encryption currently available (TLSv1.2/1.3 with modern ciphers). The passwords are not recoverable in case of a breach and are hashed using state of the art algorithms.</Translate>
        </p>
        <p>
          <Translate>If you wish to have data at rest encryption, it needs to be done during the web server installation, and is not the concern of the software itself.</Translate>
        </p>
      </>
    ),
  },
  {
    id: "is-elabftw-still-maintained",
    question: translate({message: "Is eLabFTW still maintained?"}),
    answer: (
      <>
        <p>
          <Translate>Yes. The project is actively maintained and updated. You can look at the release history on</Translate>{" "}
          <a href="https://github.com/elabftw/elabftw/releases" target="_blank" rel="noreferrer">
            GitHub
          </a>
          .
        </p>
      </>
    ),
  },
  {
    id: "will-i-be-able-to-import-my-plasmids-antibodies-whatever-in-the-database-from-a-excel-file",
    question: translate({message: "Will I be able to import my plasmids/antibodies/whatever in the database from a Excel file?"}),
    answer: (
      <>
        <p>
          <Translate>Yes. You can import data into the database from a file, either from the web interface, or by using a dedicated import script. See</Translate>{" "}
          <DocLink docId="tutorials/import-csv"><Translate>Tutorial to import data programmatically</Translate></DocLink>.
        </p>
      </>
    ),
  },
  {
    id: "can-i-try-it-before-i-install-it",
    question: translate({message: "Can I try it before I install it?"}),
    answer: (
      <>
        <p>
          <Translate>Yes. There is a demo instance available. See</Translate>{" "}
          <a href="https://demo.elabftw.net" target="_blank" rel="noreferrer">
            demo.elabftw.net
          </a>
          .
        </p>
      </>
    ),
  },
  {
    id: "what-are-the-technical-requirements",
    question: translate({message: "What are the technical requirements to install it?"}),
     answer: (
      <>
        <p><Translate>eLabFTW is a server software that should be installed on a server.</Translate></p>
        <h5><Translate>Requirements for the server</Translate></h5>
        <p>
          <Translate>The following specification has been shown to perform well for an instance of several hundred daily users. The more users using the instance, the more CPU and RAM you'll need.</Translate>
        </p>
        <p>
          <strong><Translate>Hardware</Translate></strong>
        </p>
        <p>
          <Translate>At least 2 GB of RAM, a processor above 2 GHz (preferably multi-core) and an SSD with a few GB free.</Translate>
        </p>
        <p>
          <strong><Translate>Software</Translate></strong>
        </p>
        <p>
          <Translate>The operating system of the server must be a flavor of GNU/Linux. We recommend Rocky Linux or RHEL.</Translate>
        </p>
        <p>
          <Translate>The service runs in containers (</Translate>
          <a href="https://www.docker.com" target="_blank" rel="noreferrer">
            Docker
          </a>{" "}
          <Translate>or</Translate>{" "}
          <a href="https://podman.io" target="_blank" rel="noreferrer">
            Podman
          </a>
          <Translate>), which are a Linux specific technology.</Translate>
        </p>
        <p>
          <Translate>A</Translate> <strong>MySQL</strong> <Translate>database service is required. You can deploy a MySQL service with Docker by following the standard installation procedure, or use an existing separate MySQL server. Only</Translate> <strong>MySQL</strong> <Translate>is supported. Not PostgreSQL, not MariaDB, not SQLite.</Translate>
        </p>
        <h5><Translate>Requirements for the clients (users)</Translate></h5>
        <ul>
          <li>
            <Translate>Any operating system with either Firefox, or Chrome based browser (Chrome, Chromium, Edge, Brave, Opera). Safari is</Translate>{" "}
            <a
              href="https://github.com/elabftw/elabftw/issues?q=is%3Aissue%20state%3Aclosed%20label%3A%22Safari%3A%20why%20are%20you%20like%20this%3F%22"
              target="_blank"
              rel="noreferrer"
            >
              <Translate>known to cause issues</Translate>
            </a>{" "}
            <Translate>and is not officially supported. Internet Explorer is not supported.</Translate>
          </li>
          <li><Translate>An internet connection.</Translate></li>
        </ul>
      </>
    ),
  },
  {
    id: "what-about-data-retention-traceability",
    question: translate({message: "What about data retention/traceability"}),
    answer: translate({message: "There is a full audit log and revision history for entries. You can lock entries to prevent further edits. Timestamping and immutable archives can be used to strengthen traceability and integrity of records."}),
  },
  {
    id: "is-it-compliant-to-21cfr-part-11",
    question: translate({message: "Is it compliant to 21CFR Part 11?"}),
    answer: translate({message: "eLabFTW provides a number of features that help with compliance (audit trail, electronic signatures, access controls, immutable archives, etc.). Ultimately, compliance depends on how the system is configured, validated, and used within your organization."}),
  },
  {
    id: "what-about-gmp-compliance",
    question: translate({message: "What about GMP compliance?"}),
    answer: (
     <>
        <p>
          <strong><Translate>GMP Compliance Statement for eLabFTW</Translate></strong>
        </p>
        <h5>1. Introduction</h5>
        <p>
          <Translate>eLabFTW is an open-source electronic lab notebook (ELN) and database designed for academic, industrial, and research institutions. This document outlines how eLabFTW complies with Good Manufacturing Practice (GMP) requirements, particularly in contexts where digital recordkeeping must meet regulatory standards.</Translate>
        </p>
        <h5><Translate>2. System Overview</Translate></h5>
        <p><Translate>eLabFTW provides features essential for compliance with GMP, including:</Translate></p>
        <ul>
          <li><Translate>Secure and tamper-evident electronic recordkeeping</Translate></li>
          <li><Translate>Comprehensive audit trails</Translate></li>
          <li><Translate>User authentication and access control</Translate></li>
          <li><Translate>Version control of records</Translate></li>
          <li><Translate>Role-based permission management</Translate></li>
          <li><Translate>Timestamped entries</Translate></li>
        </ul>
        <h5><Translate>3. GMP-Relevant Compliance Features</Translate></h5>
        <h5><Translate>3.1 Data Integrity and Security</Translate></h5>
        <p><Translate>eLabFTW ensures data integrity through:</Translate></p>
        <ul>
          <li><Translate>Enforced HTTPS connections</Translate></li>
          <li><Translate>Encrypted data in transit</Translate></li>
          <li><Translate>Automatic backups</Translate></li>
          <li><Translate>Tamper-evident log entries</Translate></li>
        </ul>
        <h5><Translate>3.2 Audit Trails</Translate></h5>
        <p>
          <Translate>Nearly every action performed in eLabFTW is logged. The audit trail includes:</Translate>
        </p>
        <ul>
          <li><Translate>Timestamp of the action</Translate></li>
          <li><Translate>User identity</Translate></li>
          <li><Translate>Nature of the change (e.g., edit, delete)</Translate></li>
          <li><Translate>Linked records or experiments</Translate></li>
        </ul>
        <h5><Translate>3.3 User Management and Access Control</Translate></h5>
        <ul>
          <li><Translate>Each user has a unique login with secure password requirements</Translate></li>
          <li><Translate>Role-based access controls limit user permissions</Translate></li>
          <li><Translate>Admins can assign and revoke roles</Translate></li>
          <li><Translate>Inactive users can be disabled to maintain access security</Translate></li>
        </ul>
        <h5><Translate>3.4 Electronic Signatures</Translate></h5>
        <p><Translate>eLabFTW supports electronic signatures that are:</Translate></p>
        <ul>
          <li><Translate>Unique to each user</Translate></li>
          <li><Translate>Tied to a specific time and action</Translate></li>
          <li><Translate>Stored in immutable archives</Translate></li>
          <li><Translate>Using state of the art cryptography</Translate></li>
        </ul>
        <h5><Translate>3.5 Validation and Qualification</Translate></h5>
        <p><Translate>eLabFTW supports system validation through:</Translate></p>
        <ul>
          <li><Translate>Open-source codebase (fully inspectable)</Translate></li>
          <li><Translate>Documented update logs and change management</Translate></li>
        </ul>
        <h5><Translate>3.6 Data Retention and Exportability</Translate></h5>
        <ul>
          <li><Translate>Data can be exported in human-readable and machine-readable formats</Translate></li>
          <li><Translate>Archived data remains accessible and readable</Translate></li>
          <li><Translate>Long-term retention complies with GMP recordkeeping requirements</Translate></li>
        </ul>
        <h5><Translate>4. Implementation Best Practices</Translate></h5>
        <p><Translate>To ensure GMP compliance, administrators should:</Translate></p>
        <ul>
          <li><Translate>Implement validated backup strategies</Translate></li>
          <li><Translate>Maintain system validation documentation</Translate></li>
          <li><Translate>Define and enforce access policies</Translate></li>
          <li><Translate>Perform regular audits using eLabFTW's built-in reporting tools</Translate></li>
          <li><Translate>Train users on GMP principles and proper usage of eLabFTW</Translate></li>
        </ul>
        <h5>5. Conclusion</h5>
        <p>
          <Translate>When properly configured and maintained, eLabFTW provides the necessary functionality to support GMP compliance in electronic documentation and laboratory recordkeeping environments.</Translate>
        </p>
      </>
    ),
  },
  {
    id: "is-there-a-plugin-system",
    question: translate({message: "Is there a plugin system?"}),
    answer: (
      <>
        <p><Translate>There is no plugin system, but there is an API.</Translate></p>
        <ul>
          <li><Translate>You can use the API to create scripts that interact with eLabFTW</Translate></li>
          <li><Translate>You can create external tools or integrations using the API</Translate></li>
        </ul>
      </>
    ),
  },
  {
    id: "is-it-totally-free",
    question: translate({message: "Is it totally free?"}),
    answer: (
      <>
        <p>
          <Translate>Yes, it is free software (as in speech) and also free as in beer. However, you will still need a server and technical know-how to deploy it securely.</Translate>
        </p>
        <p>
          <Translate>If you are looking for hosting (SaaS) options, check</Translate>{" "}
          <a href="https://www.deltablot.com/elabftw" target="_blank" rel="noreferrer">
            Deltablot.com
          </a>
          .
        </p>
      </>
    ),
  },
  {
    id: "what-is-the-meaning-of-ftw",
    question: translate({message: "What is the meaning of 'FTW'?"}),
    answer: (
      <>
        <p><Translate>One of those:</Translate></p>
        <ul>
          <li>For The World</li>
          <li>For Those Wondering</li>
          <li>For The Worms</li>
          <li>Forever Two Wheels</li>
          <li>Free The Wookies</li>
          <li>Forward The Word</li>
          <li>Forever Together Whenever</li>
          <li>Face The World</li>
          <li>Forget The World</li>
          <li>Free To Watch</li>
          <li>Feed The World</li>
          <li>Feel The Wind</li>
          <li>Feel The Wrath</li>
          <li>Fight To Win</li>
          <li>Find The Waldo</li>
          <li>Finding The Way</li>
          <li>Flying Training Wing</li>
          <li>Follow The Way</li>
          <li>For The Wii</li>
          <li>For The Win</li>
          <li>For The Wolf</li>
          <li>Free The Weed</li>
          <li>Free The Whales</li>
          <li>From The Wilderness</li>
          <li>Freedom To Work</li>
          <li>For The Warriors</li>
          <li>Full Time Workers</li>
          <li>Fabricated To Win</li>
          <li>Furiously Taunted Wookies</li>
          <li>Flash The Watch</li>
        </ul>
      </>
    ),
  },
];

function openAndScrollToHash(hash: string) {
  const id = (hash || '').slice(1);
  if (!id) return;

  const details = document.getElementById(id) as HTMLDetailsElement | null;
  if (!details) return;

  // If Docusaurus thinks it's collapsed, trigger its own handler by clicking summary
  const collapsed = details.getAttribute('data-collapsed') === 'true';
  const summary = details.querySelector('summary') as HTMLElement | null;

  if (collapsed && summary) {
    summary.click();
  } else {
    // Fallback for native behavior
    details.open = true;
  }

  details.scrollIntoView({behavior: 'smooth', block: 'start'});
}

export default function HomepageFAQ(): ReactNode {
  const location = useLocation();
   useEffect(() => {
    if (!location.hash) return;
    openAndScrollToHash(location.hash)
  }, [location.hash]);
  return (
    <section className={styles.faqSection}>
      <div className="container">
        <h2 className={styles.title}><Translate>Frequently Asked Questions</Translate></h2>

        <div className={styles.list}>
          {FAQ.map((item) => (
            <Details
              key={item.id}
              id={item.id}
              summary={item.question}
              className={styles.item}
               onToggle={(e) => {
                const el = e.currentTarget as HTMLDetailsElement;
                if (el.open) {
                  window.history.replaceState(null, '', `#${item.id}`);
                }
              }}
            >
              {item.answer}
            </Details>
          ))}
        </div>
      </div>
    </section>
  );
}
