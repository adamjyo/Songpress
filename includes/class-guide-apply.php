<?php
defined( 'ABSPATH' ) || exit;

/**
 * The words of the publishing guide: each society and office, who it is for, what joining costs, what to have ready and the steps.
 * Checked at each one's own site on CHECKED. A price that its own site would not show is left out, never guessed.
 * Joining, signing, tax and bank details, identity checks and paying are always the person's own; nothing here fills in or sends a form.
 */
class Songpress_GuideApply {
	const CHECKED = '2026-12-28';

	/**
	 * The societies that collect when a song is played or performed. name: as it is kept on a person. home: the country it is in.
	 * mech: 'in' when joining also covers royalties from US streams and downloads, 'ask' when that is a separate choice there.
	 */
	const SOCIETIES = array(
		'ascap' => array( 'name' => 'ASCAP', 'home' => 'us', 'mech' => '' ),
		'bmi'   => array( 'name' => 'BMI', 'home' => 'us', 'mech' => '' ),
		'sesac' => array( 'name' => 'SESAC', 'home' => 'us', 'mech' => '' ),
		'gmr'   => array( 'name' => 'GMR', 'home' => 'us', 'mech' => '' ),
		'socan' => array( 'name' => 'SOCAN', 'home' => 'ca', 'mech' => 'ask' ),
		'prs'   => array( 'name' => 'PRS', 'home' => 'gb', 'mech' => 'ask' ),
		'imro'  => array( 'name' => 'IMRO', 'home' => 'ie', 'mech' => '' ),
		'apra'  => array( 'name' => 'APRA AMCOS', 'home' => 'au', 'mech' => 'ask' ),
		'gema'  => array( 'name' => 'GEMA', 'home' => 'de', 'mech' => 'in' ),
		'sacem' => array( 'name' => 'SACEM', 'home' => 'fr', 'mech' => 'in' ),
	);

	public static function countries() {
		return array(
			'us' => __( 'United States', 'songpress' ),
			'ca' => __( 'Canada', 'songpress' ),
			'gb' => __( 'United Kingdom', 'songpress' ),
			'ie' => __( 'Ireland', 'songpress' ),
			'au' => __( 'Australia', 'songpress' ),
			'nz' => __( 'New Zealand', 'songpress' ),
			'de' => __( 'Germany', 'songpress' ),
			'fr' => __( 'France', 'songpress' ),
			'xx' => __( 'Somewhere else', 'songpress' ),
		);
	}

	/** Which society a person's own words name: a key above, 'other' for one that is not here, '' for none. "PRS for Music" is PRS. Pure. */
	public static function key_of( $text ) {
		$t = strtoupper( trim( (string) $text ) );
		if ( '' === $t || in_array( $t, array( 'NONE', 'N/A', '-' ), true ) ) {
			return '';
		}
		foreach ( self::SOCIETIES as $k => $s ) {
			if ( preg_match( '/\b' . preg_quote( strtok( $s['name'], ' ' ), '/' ) . '\b/', $t ) ) {
				return $k;
			}
		}
		return 'other';
	}

	/** The societies someone who lives there can join, the usual one first. Empty: look it up in the directory. Pure. */
	public static function for_country( $c ) {
		return array( 'us' => array( 'ascap', 'bmi' ), 'ca' => array( 'socan' ), 'gb' => array( 'prs' ), 'ie' => array( 'imro' ), 'au' => array( 'apra' ), 'nz' => array( 'apra' ), 'de' => array( 'gema' ), 'fr' => array( 'sacem' ) )[ $c ] ?? array();
	}

	public static function checked() {
		return date_i18n( 'M j, Y', strtotime( self::CHECKED . ' 00:00:00 UTC' ) );
	}

	/** The Copyright Office's online prices on a day: they went up on January 5, 2027. Pure. */
	public static function fees( $today ) {
		return $today >= '2027-01-05'
			? array( 'one' => '$55', 'standard' => '$85', 'album' => '$85', 'unreleased' => '$130' )
			: array( 'one' => '$45', 'standard' => '$65', 'album' => '$65', 'unreleased' => '$85' );
	}

	/**
	 * One walk-through: name, what (one sentence), cost, who (who can join), ready (a list), steps (a list), then (what to do once in),
	 * watch (what to look out for), links (label => address). Null for one that has none.
	 */
	public static function get( $key ) {
		$photo = __( 'A photo ID and a phone or computer with a camera', 'songpress' );
		$sign  = __( 'Read the agreement and sign it yourself.', 'songpress' );
		switch ( $key ) {
			case 'ascap':
				return array(
					'name'  => 'ASCAP',
					'what'  => __( 'Collects for you as a writer when your song is played on radio, TV, streaming, in venues and at concerts.', 'songpress' ),
					'cost'  => __( 'Free for a new writer. Writer and publisher together in one application is free too. A publisher added later is $50 on one of its pages, so check the price on the form.', 'songpress' ),
					'who'   => __( 'Writers with at least one song the public can hear. You can be with only one US society at a time.', 'songpress' ),
					'ready' => array( __( 'Your legal name, address, email and birth date', 'songpress' ), __( 'One song that is out', 'songpress' ), __( 'Your tax number', 'songpress' ), __( 'Bank details for direct deposit', 'songpress' ) ),
					'steps' => array(
						__( 'Open the ASCAP application and choose Writer. Choose Writer and Publisher if you want your own publishing name too.', 'songpress' ),
						__( 'Fill in your details. Use the same writer name as on your songs here.', 'songpress' ),
						$sign,
						__( 'Add your tax and bank details in Member Access.', 'songpress' ),
						__( 'About five business days later, look up your IPI number in Member Access and add it to your name here.', 'songpress' ),
					),
					'then'  => __( 'Register each song in Member Access: My Catalog, then Register a Work. You can do it as soon as the song is written.', 'songpress' ),
					'watch' => array( __( 'With no publishing name of your own at ASCAP, you are only signed up for the writer half.', 'songpress' ), __( 'You can only leave in a three month window each year.', 'songpress' ) ),
					'links' => array( __( 'Open the ASCAP application', 'songpress' ) => 'https://ome.ascap.com/en', __( 'ASCAP help', 'songpress' ) => 'https://www.ascap.com/help' ),
				);
			case 'bmi':
				return array(
					'name'  => 'BMI',
					'what'  => __( 'Does the same work as ASCAP. You pick one of the two.', 'songpress' ),
					'cost'  => __( 'Free for a writer. A publisher pays once: $175 for one person, $250 for a corporation or LLC, $500 for a partnership.', 'songpress' ),
					'who'   => __( 'Writers with at least one song that is being performed or soon will be, and who are in no other such society.', 'songpress' ),
					'ready' => array( __( 'Your legal name, address, email and birth date', 'songpress' ), __( 'Your tax number', 'songpress' ), __( 'Bank details for direct deposit', 'songpress' ) ),
					'steps' => array(
						__( 'Open the BMI page for joining and choose Writer.', 'songpress' ),
						__( 'Fill in your details. Use the same writer name as on your songs here.', 'songpress' ),
						$sign,
						__( 'Add your tax and bank details in your BMI account.', 'songpress' ),
						__( 'Add the IPI number BMI gives you to your name here.', 'songpress' ),
					),
					'then'  => __( 'Register each song in BMI Online Services. It is free. BMI takes songs that are recorded or published.', 'songpress' ),
					'watch' => array( __( 'With no publisher on a song, BMI pays the writer both halves, so a publishing name is not needed to start.', 'songpress' ), __( 'The writer agreement runs two years and renews by itself. To leave, write to BMI three to six months before it ends.', 'songpress' ) ),
					'links' => array( __( 'Open BMI\'s joining page', 'songpress' ) => 'https://www.bmi.com/join' ),
				);
			case 'socan':
				return array(
					'name'  => 'SOCAN',
					'what'  => __( 'Canada\'s society. It collects when your song is played or performed, and for copies and streams if you also choose Reproduction Rights.', 'songpress' ),
					'cost'  => __( 'Free.', 'songpress' ),
					'who'   => __( 'Writers with a song that has been published, recorded or performed.', 'songpress' ),
					'ready' => array( __( 'Your legal name, address and birth date', 'songpress' ), __( 'One song title', 'songpress' ), __( 'Bank details', 'songpress' ) ),
					'steps' => array( __( 'Open the SOCAN page for joining and choose Writer.', 'songpress' ), __( 'Fill in your details.', 'songpress' ), __( 'Choose Reproduction Rights too if you want SOCAN to collect for streams and copies. That is a separate choice.', 'songpress' ), $sign, __( 'Add the IPI number SOCAN gives you to your name here.', 'songpress' ) ),
					'then'  => __( 'Register each song in your SOCAN account.', 'songpress' ),
					'watch' => array( __( 'If SOCAN has your Reproduction Rights for the US, you don\'t join The MLC as well.', 'songpress' ), __( 'The agreement renews every two years.', 'songpress' ) ),
					'links' => array( __( 'Open SOCAN\'s joining page', 'songpress' ) => 'https://www.socan.com/join-socan/' ),
				);
			case 'prs':
				return array(
					'name'  => 'PRS',
					'what'  => __( 'The UK\'s society. PRS collects when your song is played or performed. MCPS, joined through the same place, collects for copies and streams.', 'songpress' ),
					'cost'  => __( 'There is a joining fee, paid once. PRS shows the price when you apply. It is £30 if you are under 25.', 'songpress' ),
					'who'   => __( 'Writers whose songs are played, streamed or performed.', 'songpress' ),
					'ready' => array( __( 'Your legal name, address and birth date', 'songpress' ), __( 'Bank details', 'songpress' ) ),
					'steps' => array( __( 'Open the PRS page for joining and choose Writer.', 'songpress' ), __( 'Choose PRS, or PRS and MCPS.', 'songpress' ), __( 'Fill in your details and pay the fee.', 'songpress' ), $sign, __( 'Add the IPI number PRS gives you to your name here.', 'songpress' ) ),
					'then'  => __( 'Register each song in your PRS account.', 'songpress' ),
					'watch' => array( __( 'If MCPS collects for you in the US, you don\'t join The MLC as well.', 'songpress' ) ),
					'links' => array( __( 'Open the PRS joining page', 'songpress' ) => 'https://www.prsformusic.com/music-and-royalties/join' ),
				);
			case 'imro':
				return array(
					'name'  => 'IMRO',
					'what'  => __( 'Ireland\'s society. It collects when your song is played or performed.', 'songpress' ),
					'cost'  => __( 'Free.', 'songpress' ),
					'who'   => __( 'Writers with a song that is out, was broadcast in the last two years, or was performed live twelve times in the last two years.', 'songpress' ),
					'ready' => array( __( 'Proof of the release, broadcast or concerts', 'songpress' ), __( 'Photo ID', 'songpress' ), __( 'Bank details', 'songpress' ) ),
					'steps' => array( __( 'Open the IMRO page for music creators and start the application.', 'songpress' ), __( 'Add your proof and your ID.', 'songpress' ), $sign, __( 'Add the IPI number IMRO gives you to your name here.', 'songpress' ) ),
					'then'  => __( 'Register each song in your IMRO account.', 'songpress' ),
					'watch' => array( __( 'IMRO doesn\'t cover streams and downloads in the US. The MLC does that.', 'songpress' ) ),
					'links' => array( __( 'Open the IMRO page', 'songpress' ) => 'https://imro.ie/music-creators/' ),
				);
			case 'apra':
				return array(
					'name'  => 'APRA AMCOS',
					'what'  => __( 'The society for Australia and New Zealand. APRA collects when your song is played or performed. AMCOS collects for copies and streams.', 'songpress' ),
					'cost'  => __( 'Free, for both.', 'songpress' ),
					'who'   => __( 'Writers with at least one song that is performed, broadcast or streaming, and who are in no other such society.', 'songpress' ),
					'ready' => array( __( 'Your legal name, address and birth date', 'songpress' ), __( 'One song title', 'songpress' ), __( 'Bank details', 'songpress' ) ),
					'steps' => array( __( 'Open the APRA AMCOS page and join as a writer.', 'songpress' ), __( 'Apply to AMCOS as well if you want it to collect for copies and streams.', 'songpress' ), $sign, __( 'Add the IPI number you get to your name here.', 'songpress' ) ),
					'then'  => __( 'Register each song in your APRA AMCOS account.', 'songpress' ),
					'watch' => array( __( 'If AMCOS collects for you in the US, you don\'t join The MLC as well.', 'songpress' ) ),
					'links' => array( __( 'Open the APRA AMCOS page', 'songpress' ) => 'https://www.apraamcos.com.au/music-creators/join-as-a-writer' ),
				);
			case 'gema':
				return array(
					'name'  => 'GEMA',
					'what'  => __( 'Germany\'s society. It collects when your song is played, performed, copied or streamed, all in one agreement.', 'songpress' ),
					'cost'  => __( '€107.10 once, tax included, then €50 a year. At 30 or younger the first fee is waived.', 'songpress' ),
					'who'   => __( 'Writers. Each person joins on their own, not as a band.', 'songpress' ),
					'ready' => array( __( 'Your legal name, address and birth date', 'songpress' ), __( 'Bank details', 'songpress' ) ),
					'steps' => array( __( 'Open the GEMA page and start the application.', 'songpress' ), __( 'Fill in your details and pay the fee.', 'songpress' ), $sign, __( 'Wait a few weeks for GEMA\'s answer.', 'songpress' ), __( 'Add the IPI number GEMA gives you to your name here.', 'songpress' ) ),
					'then'  => __( 'Register each song in your GEMA account.', 'songpress' ),
					'watch' => array( __( 'GEMA covers streams and downloads too, so you don\'t join The MLC as well.', 'songpress' ) ),
					'links' => array( __( 'Open the GEMA page', 'songpress' ) => 'https://www.gema.de/en/music-creators/become-a-member' ),
				);
			case 'sacem':
				return array(
					'name'  => 'SACEM',
					'what'  => __( 'France\'s society. It collects when your song is played, performed, copied or streamed, all in one agreement.', 'songpress' ),
					'cost'  => __( 'There is a joining fee. SACEM shows the price when you apply.', 'songpress' ),
					'who'   => __( 'Writers with at least one song and proof that it is used.', 'songpress' ),
					'ready' => array( __( 'Your legal name, address and birth date', 'songpress' ), __( 'Proof that a song is out or was performed', 'songpress' ), __( 'Bank details', 'songpress' ) ),
					'steps' => array( __( 'Open the SACEM page and start the application.', 'songpress' ), __( 'Add your proof and pay the fee.', 'songpress' ), $sign, __( 'Add the IPI number SACEM gives you to your name here.', 'songpress' ) ),
					'then'  => __( 'Register each song in your SACEM account.', 'songpress' ),
					'watch' => array( __( 'SACEM covers streams and downloads too, so you don\'t join The MLC as well.', 'songpress' ) ),
					'links' => array( __( 'About joining SACEM', 'songpress' ) => 'https://www.sacem.lu/en/music-creators/become-a-member' ),
				);
			case 'sesac':
			case 'gmr':
				return array(
					'name'  => 'sesac' === $key ? 'SESAC' : 'GMR',
					'what'  => __( 'Collects when your song is played or performed. It only takes writers it has invited.', 'songpress' ),
					'cost'  => '',
					'who'   => __( 'Writers with an invitation. Without one, choose ASCAP or BMI.', 'songpress' ),
					'ready' => array(),
					'steps' => array(),
					'then'  => __( 'Register each song the way your contact there tells you.', 'songpress' ),
					'watch' => array(),
					'links' => array(),
				);
			case 'abroad':
				return array(
					'name'  => __( 'Your country\'s society', 'songpress' ),
					'what'  => __( 'Nearly every country has a society that collects when your song is played or performed. You usually join the one where you live.', 'songpress' ),
					'cost'  => __( 'It differs by society. Look at its own site.', 'songpress' ),
					'who'   => '',
					'ready' => array( __( 'Your legal name, address and birth date', 'songpress' ), __( 'Photo ID', 'songpress' ), __( 'Bank details', 'songpress' ) ),
					'steps' => array( __( 'Open the directory and find your country.', 'songpress' ), __( 'Join as a writer on that society\'s own site.', 'songpress' ), $sign, __( 'Ask whether it also collects for streams and downloads in the US. If it does, you don\'t join The MLC.', 'songpress' ), __( 'Add the society and your IPI number to your name here.', 'songpress' ) ),
					'then'  => __( 'Register each song in your account there.', 'songpress' ),
					'watch' => array(),
					'links' => array( __( 'Open the directory of societies', 'songpress' ) => 'https://www.cisac.org/members-directory-0', __( 'Societies that cover US streams', 'songpress' ) => 'https://www.themlc.com/cmo-members' ),
				);
			case 'publisher':
				return array(
					'name'  => __( 'Your own publishing name', 'songpress' ),
					'what'  => __( 'Performance money is split in two: half for the writer, half for the publisher. If nobody else publishes your songs, a publishing name of your own collects the second half.', 'songpress' ),
					'cost'  => __( 'ASCAP: free when you join as writer and publisher together. BMI: $175 to $500 once, but BMI pays the writer both halves when a song has no publisher.', 'songpress' ),
					'who'   => __( 'Writers who publish their own songs. With BMI most writers can skip this.', 'songpress' ),
					'ready' => array( __( 'Three names you like, since the first may be taken', 'songpress' ), __( 'Your tax number, or the company\'s', 'songpress' ) ),
					'steps' => array( __( 'Choose a name that isn\'t used yet.', 'songpress' ), __( 'Apply for it at the same society you are with as a writer.', 'songpress' ), $sign, __( 'Add the name and its IPI number under People, Publishers.', 'songpress' ), __( 'Put it as the publisher on your songs.', 'songpress' ) ),
					'then'  => '',
					'watch' => array( __( 'A company or partnership has its own tax and state rules. Ask an accountant if you are thinking of forming one.', 'songpress' ) ),
					'links' => array( __( 'ASCAP: join as a publisher', 'songpress' ) => 'https://www.ascap.com/help/my-ascap-membership/join-as-publisher', __( 'BMI: joining', 'songpress' ) => 'https://www.bmi.com/join' ),
				);
			case 'mlc':
				return array(
					'name'  => 'The MLC',
					'what'  => __( 'Collects what US streaming and download services owe the song itself. ASCAP and BMI don\'t collect that.', 'songpress' ),
					'cost'  => __( 'Free.', 'songpress' ),
					'who'   => __( 'Writers who publish their own songs, and publishers. Skip it if a publisher or administrator already collects for your songs.', 'songpress' ),
					'ready' => array( $photo, __( 'Your tax form: W-9 in the US, W-8BEN elsewhere. The name has to match your tax records.', 'songpress' ), __( 'Bank details', 'songpress' ), __( 'Your IPI number, if you have it', 'songpress' ) ),
					'steps' => array(
						__( 'Open The MLC\'s page and create an account.', 'songpress' ),
						__( 'Pass the ID check with your photo ID and a selfie. It takes a few minutes.', 'songpress' ),
						__( 'In your account, choose Create a Member. This is a second step that many people miss.', 'songpress' ),
						__( 'Add your bank and tax details.', 'songpress' ),
						__( 'Wait one to two days for The MLC to approve you.', 'songpress' ),
					),
					'then'  => __( 'Register each released song: Works Registration, then Individual Registration Tool. Search first, because the song may be there already.', 'songpress' ),
					'watch' => array( __( 'It doesn\'t need a copyright registration.', 'songpress' ) ),
					'links' => array( __( 'Open The MLC', 'songpress' ) => 'https://www.themlc.com/get-started' ),
				);
			case 'soundex':
				return array(
					'name'  => 'SoundExchange',
					'what'  => __( 'Collects for the recording, not the song, when it plays on US internet radio and satellite radio, such as SiriusXM and Pandora.', 'songpress' ),
					'cost'  => __( 'Free.', 'songpress' ),
					'who'   => __( 'Whoever performs on a recording and whoever owns it. Half goes to the owner, 45% to the featured artist and 5% to other players.', 'songpress' ),
					'ready' => array( __( 'Photo ID and your birth date', 'songpress' ), __( 'Every artist name you use', 'songpress' ), __( 'Bank details and a voided check', 'songpress' ), __( 'Your tax form: W-9 in the US, W-8BEN elsewhere', 'songpress' ) ),
					'steps' => array(
						__( 'Open the SoundExchange page and register.', 'songpress' ),
						__( 'Choose performer, owner or both. If you made and paid for your own recordings, that is usually both. You can\'t change it later.', 'songpress' ),
						__( 'Add your artist names, ID, tax form and bank details.', 'songpress' ),
						$sign,
					),
					'then'  => __( 'In SoundExchange Direct, open My Catalog and add each recording with its ISRC. Then mark it here under Registrations, SoundExchange.', 'songpress' ),
					'watch' => array( __( 'Without a tax form it holds back 24% in the US and 30% elsewhere.', 'songpress' ) ),
					'links' => array( __( 'Open SoundExchange', 'songpress' ) => 'https://www.soundexchange.com/register/' ),
				);
		}
		return null;
	}

	/** Copyright in plain words, on its own page. $today picks the prices; $uses_ai adds the part on AI. */
	public static function copyright_html( $today, $uses_ai ) {
		$f  = self::fees( $today );
		$p  = function ( $t ) {
			return '<p>' . esc_html( $t ) . '</p>';
		};
		$o  = '<div class="spg-text"><p class="spg-lead">' . esc_html__( 'Your song is copyrighted, free, the moment you write it down or record it. There is nothing to file for that.', 'songpress' ) . '</p>';
		$o .= '<h4>' . esc_html__( 'What paid registration adds', 'songpress' ) . '</h4>';
		$o .= $p( __( 'Registering with the US Copyright Office is optional. It mainly matters if you ever have to sue someone in the US for copying your song, because a US song must be registered before you can.', 'songpress' ) );
		$o .= $p( __( 'You don\'t need it to be paid. ASCAP, BMI, The MLC and SoundExchange all pay without it.', 'songpress' ) );
		$o .= '<h4>' . esc_html__( 'When it is worth paying for', 'songpress' ) . '</h4>';
		$o .= $p( __( 'Mostly for songs that earn well, or that are likely to be licensed for film, TV or an ad. For a song that earns a few dollars a year it usually isn\'t.', 'songpress' ) );
		$o .= '<h4>' . esc_html__( 'The cheapest way', 'songpress' ) . '</h4>';
		$o .= $p( __( 'Register songs together. Every song on the form needs at least one writer in common.', 'songpress' ) );
		$o .= '<ul class="spg-fees"><li><b>' . esc_html( $f['album'] ) . '</b> ' . esc_html__( 'Up to 20 songs from one released album', 'songpress' ) . '</li><li><b>' . esc_html( $f['unreleased'] ) . '</b> ' . esc_html__( 'Up to 10 songs that aren\'t out yet', 'songpress' ) . '</li><li><b>' . esc_html( $f['one'] ) . '</b> ' . esc_html__( 'One song that you alone wrote and own', 'songpress' ) . '</li><li><b>' . esc_html( $f['standard'] ) . '</b> ' . esc_html__( 'Any other single song', 'songpress' ) . '</li></ul>';
		$ai = '<h4>' . esc_html__( 'If you use AI', 'songpress' ) . '</h4>'
			. $p( __( 'Copyright covers only what a person made. The words and music you wrote count, and parts an AI tool made don\'t. The form asks you to say what AI made and leave it out.', 'songpress' ) )
			. $p( sprintf( /* translators: %s: a price */ __( 'If AI made more than a small part, the Copyright Office says to use its Standard Application, one song at a time (%s).', 'songpress' ), $f['standard'] ) );
		$o .= $ai;
		$o .= '<h4>' . esc_html__( 'If you decide to register', 'songpress' ) . '</h4>';
		$o .= $p( __( 'You do it on the Copyright Office\'s own site. The form asks you to certify that everything is true, so that part and the payment are yours. When the certificate comes, add its number to the song under Publishing.', 'songpress' ) );
		$o .= '<p class="spg-links">' . self::link( __( 'Open the Copyright Office', 'songpress' ), 'https://www.copyright.gov/registration/' ) . self::link( __( 'Its prices', 'songpress' ), 'https://www.copyright.gov/about/fees.html' ) . self::link( __( 'Songs from one album', 'songpress' ), 'https://www.copyright.gov/help/faq/faq-gram.html' ) . self::link( __( 'Unreleased songs', 'songpress' ), 'https://www.copyright.gov/help/faq/faq-gruw.html' ) . ( $uses_ai ? self::link( __( 'Songs made with AI', 'songpress' ), 'https://www.copyright.gov/ai/' ) : '' ) . '</p>';
		return $o . self::fine() . '</div>';
	}

	/** Opens in the browser, never inside the app. */
	public static function link( $label, $url, $on = false ) {
		return '<a class="spe-btn' . ( $on ? ' on' : '' ) . '" target="_blank" rel="noopener" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
	}

	public static function fine() {
		return '<p class="spg-fine">' . esc_html( sprintf( /* translators: %s: a date */ __( 'Checked %s. Prices and rules can change, so go by what the form shows.', 'songpress' ), self::checked() ) ) . '</p>';
	}
}
