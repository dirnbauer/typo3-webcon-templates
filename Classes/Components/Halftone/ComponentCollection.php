<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\Halftone;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\Component\AbstractComponentCollection;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * Fluid 5.3 component collection of the Halftone theme (contract §4).
 *
 * Templates declare it per file:
 *   xmlns:halftone="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/Halftone/ComponentCollection"
 * and call <halftone:atom.kicker …>, <halftone:molecule.card …>, <halftone:organism.plate …>.
 * Components live in Resources/Private/Themes/Halftone/Components/{Atom,Molecule,Organism,Layout}/<Name>/<Name>.fluid.html.
 */
final class ComponentCollection extends AbstractComponentCollection
{
    public function getTemplatePaths(): TemplatePaths
    {
        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:webcon_templates/Resources/Private/Themes/Halftone/Components/'),
        ]);

        return $templatePaths;
    }
}
