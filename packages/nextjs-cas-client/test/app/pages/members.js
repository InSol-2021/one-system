/** The Pages Router serves the props of a page as JSON, too, at /_next/data. */
export const getStaticProps = () => ({ props: { content: 'PROTECTED PAGE' } });

export default function MembersPage({ content }) {
  return <p>{content}</p>;
}
