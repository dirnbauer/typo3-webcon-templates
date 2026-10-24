<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\Parley;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\Component\AbstractComponentCollection;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * Fluid 5.3 component collection of the Parley theme (contract §4).
 *
 * Templates declare it per file:
 *   xmlns:parley="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/Parley/ComponentCollection"
 * and call <parley:atom.button …>, <parley:molecule.sectionHeader …>, <parley:organism.siteHeader …>.
 * Components live in Resources/Private/Themes/Parley/Components/{Atom,Molecule,Organism,Layout}/<Name>/<Name>.fluid.html.
 */
final class ComponentCollection extends AbstractComponentCollection
{
    public function getTemplatePaths(): TemplatePaths
    {
        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:webcon_templates/Resources/Private/Themes/Parley/Components/'),
        ]);

        return $templatePaths;
    }
}
