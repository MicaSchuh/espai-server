package app.espai.search;

/**
 *
 * @author rborowski
 */
public class SearchStat {
  
  private String name;
  private String label;
  private Integer min;
  private Integer max;
  private Integer selectedMin;
  private Integer selectedMax;
  
  public SearchStat() {
    
  }
  
  public SearchStat(String name, String label) {
    this.name = name;
    this.label = label;
  }
  
  public SearchStat(String name, String label, Integer selectedMin, Integer selectedMax) {
    this.name = name;
    this.label = label;
    this.selectedMin = selectedMin;
    this.selectedMax = selectedMax;
  }

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the name
   */
  public String getName() {
    return name;
  }
  
  /**
   * @param name the name to set
   */
  public void setName(String name) {
    this.name = name;
  }
  
  /**
   * @return the label
   */
  public String getLabel() {
    return label;
  }
  
  /**
   * @param label the label to set
   */
  public void setLabel(String label) {
    this.label = label;
  }
  
  /**
   * @return the min
   */
  public Integer getMin() {
    return min;
  }
  
  /**
   * @param min the min to set
   */
  public void setMin(Integer min) {
    this.min = min;
  }
  
  /**
   * @return the max
   */
  public Integer getMax() {
    return max;
  }
  
  /**
   * @param max the max to set
   */
  public void setMax(Integer max) {
    this.max = max;
  }

  /**
   * @return the selectedMin
   */
  public Integer getSelectedMin() {
    return selectedMin;
  }

  /**
   * @param selectedMin the selectedMin to set
   */
  public void setSelectedMin(Integer selectedMin) {
    this.selectedMin = selectedMin;
  }

  /**
   * @return the selectedMax
   */
  public Integer getSelectedMax() {
    return selectedMax;
  }

  /**
   * @param selectedMax the selectedMax to set
   */
  public void setSelectedMax(Integer selectedMax) {
    this.selectedMax = selectedMax;
  }
  //</editor-fold>
  
}
